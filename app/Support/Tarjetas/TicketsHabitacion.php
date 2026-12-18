<?php

namespace App\Support\Tarjetas;

use App\Models\Derecho;
use App\Models\Envio;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\ReservaHabitacion;
use App\Models\ReservaRef;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Enmascarar;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\ContactoIcg;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Icg\LineaReservaIcg;
use App\Support\Icg\OcupanteIcg;
use App\Support\Icg\ReservaIcg;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ticket por habitación (V0.1 R7 a R14, Fase 4.3). Lo crea y lo mantiene el sistema desde los desayunos
 * calculados del ICG (4.2); recepción ya no emite (R19).
 * - Nace cuando una habitación Ocupada tiene al menos un desayuno.
 * - Si cambian sus desayunos, se reenvía el mismo código (solo entonces: Jesús, 2026-12-17).
 * - Se anula si la habitación o la reserva se anula en el ICG, y vence tras el check-out (vencer()).
 * - Se envía a cada ocupante con correo o teléfono válido, por los dos canales; si ninguno tiene, al contacto de la reserva.
 */
class TicketsHabitacion
{
    public function __construct(private readonly IcgGateway $icg, private readonly Anulacion $anulacion) {}

    /**
     * Revisa los tickets de las habitaciones de la reserva recién releída.
     *
     * @return array{creados: int, reenviados: int, anulados: int}
     */
    public function actualizar(ReservaRef $ref): array
    {
        $resumen = ['creados' => 0, 'reenviados' => 0, 'anulados' => 0];
        $cabeceraAnulada = in_array($ref->estado_icg, [ReservaIcg::ANULADA, ReservaIcg::NO_SHOW], true);
        $habitaciones = $ref->habitacionesIcg()->with('derechos')->get();

        // Habitaciones que ya no están en el ICG: su ticket se anula como si se hubiera cancelado.
        foreach (Tarjeta::where('reserva_ref_id', $ref->id)->where('tipo', Tarjeta::HABITACION)->whereNotNull('linea')->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->get() as $tarjeta) {
            $hab = $habitaciones->firstWhere('linea', $tarjeta->linea);

            if ($cabeceraAnulada || ! $hab || in_array($hab->estado, [LineaReservaIcg::ANULADA, LineaReservaIcg::NO_SHOW], true)) {
                $this->anulacion->porIcg($tarjeta);
                $resumen['anulados']++;
            }
        }

        if ($cabeceraAnulada) {
            return $resumen;
        }

        foreach ($habitaciones as $hab) {
            $activa = Tarjeta::where('reserva_ref_id', $ref->id)->where('linea', $hab->linea)->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->first();
            $huella = self::huella($hab);

            if ($activa) {
                // La habitación volvió a un estado sin desayuno (p. ej. "sin llegar"): solo se avisa, una vez.
                if (! in_array($hab->estado, [LineaReservaIcg::OCUPADA, LineaReservaIcg::CHECK_OUT], true) && $ref->alerta_cancelacion_en === null) {
                    $ref->update(['alerta_cancelacion_en' => now()]);
                    Auditor::registrar('AVISO_RESERVA_ICG', $activa, despues: ['codigo' => $activa->codigo, 'estado_habitacion' => $hab->estado], usuarioId: null);
                }

                $activa->update(['habitacion' => $hab->habitacion ?: null, 'valido_desde' => $hab->entrada, 'valido_hasta' => $hab->salida]);

                if ($activa->estado === Tarjeta::ACTIVA && $activa->huella_derechos !== $huella && $huella !== null) {
                    $tipo = $activa->envios()->exists() ? Envio::REENVIO : Envio::ENVIO;

                    if ($this->enviarAutomatico($activa, $tipo)) {
                        $activa->update(['huella_derechos' => $huella]);
                        $resumen['reenviados'] += $tipo === Envio::REENVIO ? 1 : 0;
                    }
                }

                continue;
            }

            if ($hab->estado !== LineaReservaIcg::OCUPADA || $huella === null || ! $this->puedeNacer($ref, $hab)) {
                continue;
            }

            if ($tarjeta = $this->crear($ref, $hab)) {
                $resumen['creados']++;

                if ($this->enviarAutomatico($tarjeta, Envio::ENVIO)) {
                    $tarjeta->update(['huella_derechos' => $huella]);
                }
            }
        }

        // Contingencias de estas habitaciones: quedan por conciliar con su ticket (R29).
        app(Conciliacion::class)->marcar($ref);

        return $resumen;
    }

    /**
     * Vence los tickets de las habitaciones con check-out, pasado el cierre del desayuno del día de salida (R10).
     * Lo no consumido queda registrado a favor del hotel.
     */
    public function vencer(): int
    {
        $hoy = CarbonImmutable::today();
        // El día de salida vence pasado el último cierre: un adicional de almuerzo o cena vale hasta la salida (Fase 4.8).
        $cierre = Hotel::actual()?->ultimoCierre() ?? '10:30';
        $hoyCerrado = now()->format('H:i') > $cierre;
        $vencidas = 0;

        foreach (Tarjeta::where('tipo', Tarjeta::HABITACION)->whereNotNull('linea')->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->get() as $tarjeta) {
            $hab = $tarjeta->habitacionIcg();

            if (! $hab || $hab->estado !== LineaReservaIcg::CHECK_OUT) {
                continue;
            }

            $salida = CarbonImmutable::parse($hab->salida->toDateString());

            if ($hoy->gt($salida) || ($hoy->isSameDay($salida) && $hoyCerrado) || $hoy->gt(CarbonImmutable::parse($tarjeta->valido_hasta->toDateString()))) {
                [$tocaban, $entregados] = CupoHabitacion::totales($tarjeta);
                $this->anulacion->vencer($tarjeta, max(0, $tocaban - $entregados));
                $vencidas++;
            }
        }

        return $vencidas;
    }

    /**
     * Envío pedido en recepción: a todos los ocupantes con contacto válido, o solo al de ese orden.
     *
     * @throws NoSePuedeEmitir
     * @throws IcgNoDisponible
     */
    public function reenviar(Tarjeta $tarjeta, User $usuario, ?int $orden = null): int
    {
        if ($tarjeta->estado !== Tarjeta::ACTIVA || $tarjeta->linea === null) {
            throw new NoSePuedeEmitir('Solo se reenvían tickets activos.');
        }

        $destinos = $this->destinos($tarjeta, $orden);

        if ($destinos === []) {
            throw new NoSePuedeEmitir($orden === null
                ? 'Ningún ocupante ni la reserva tiene un correo o teléfono válido. Corrige el contacto de un ocupante.'
                : 'Ese ocupante no tiene un correo ni un teléfono válido. Corrígelo primero.');
        }

        $this->registrarEnvios($tarjeta, $destinos, Envio::REENVIO, $usuario);

        return count($destinos);
    }

    /** Desayunos de la habitación con cantidad: si cambian, se reenvía el ticket. Null si no tiene ninguno. */
    public static function huella(ReservaHabitacion $hab): ?string
    {
        $datos = $hab->derechos->where('cantidad', '>', 0)
            ->map(fn (Derecho $d) => [$d->origen, $d->desde?->toDateString(), $d->hasta?->toDateString(), $d->cantidad])
            ->sort()->values()->all();

        return $datos === [] ? null : sha1(json_encode([$hab->entrada->toDateString(), $hab->salida->toDateString(), $datos]));
    }

    /** No se recrea un ticket anulado en recepción o vencido; sí uno anulado porque el ICG canceló (y volvió). */
    private function puedeNacer(ReservaRef $ref, ReservaHabitacion $hab): bool
    {
        return ! Tarjeta::where('reserva_ref_id', $ref->id)->where('linea', $hab->linea)
            ->where(fn ($q) => $q->where('estado', '!=', Tarjeta::ANULADA)->orWhere('motivo_anulacion', '!=', Anulacion::MOTIVO_ICG)->orWhereNull('motivo_anulacion'))
            ->exists();
    }

    private function crear(ReservaRef $ref, ReservaHabitacion $hab): ?Tarjeta
    {
        // Una línea por comida de sus desayunos (Fase 4.7): primero la del régimen, después las de los adicionales.
        $ids = $hab->derechos->where('cantidad', '>', 0)->whereNotNull('producto_id')
            ->sortBy(fn (Derecho $d) => [$d->origen === Derecho::REGIMEN ? 0 : 1, $d->id])->pluck('producto_id')->unique()->values();
        $productos = Producto::whereIn('id', $ids)->get()->sortBy(fn (Producto $p) => $ids->search($p->id))->values();

        if ($productos->isEmpty()) {
            Log::warning("Tickets por habitación: la habitación {$hab->habitacion} tiene desayunos sin comida en Administración → Comidas.");

            return null;
        }

        try {
            return DB::transaction(function () use ($ref, $hab, $productos) {
                $tarjeta = $this->crearConCodigoUnico([
                    'reserva_ref_id' => $ref->id, 'linea' => $hab->linea, 'habitacion' => $hab->habitacion ?: null,
                    'valido_desde' => $hab->entrada, 'valido_hasta' => $hab->salida, 'total_usd' => 0,
                    'estado' => Tarjeta::ACTIVA, 'origen' => Tarjeta::ICG, 'emitida_por' => null, 'emitida_en' => now(),
                ]);

                foreach ($productos as $producto) {
                    $tarjeta->lineas()->create([
                        'producto_id' => $producto->id, 'cantidad' => null, 'consumidos' => 0, 'precio_venta_usd' => $producto->precio_venta_usd,
                    ]);
                }

                // La reserva vuelve a dar desayuno: el aviso anterior del ICG ya no aplica.
                $ref->update(['alerta_cancelacion_en' => null]);

                Auditor::registrar('TICKET_CREADO', $tarjeta, despues: [
                    'codigo' => $tarjeta->codigo, 'num_reserva' => $ref->num_reserva, 'habitacion' => $hab->habitacion,
                    'linea' => $hab->linea, 'valido_desde' => $hab->entrada->toDateString(), 'valido_hasta' => $hab->salida->toDateString(),
                ], usuarioId: null);

                return $tarjeta;
            });
        } catch (UniqueConstraintViolationException) {
            // Otra relectura de la misma reserva lo creó al mismo tiempo.
            return null;
        }
    }

    /** Envío del sistema. Si el ICG no responde al leer los ocupantes, se intenta en la próxima relectura. */
    private function enviarAutomatico(Tarjeta $tarjeta, string $tipo): bool
    {
        try {
            $destinos = $this->destinos($tarjeta);
        } catch (IcgNoDisponible) {
            return false;
        }

        if ($destinos === []) {
            Auditor::registrar('TICKET_SIN_CONTACTO', $tarjeta, despues: ['codigo' => $tarjeta->codigo], usuarioId: null);

            return true;
        }

        $this->registrarEnvios($tarjeta, $destinos, $tipo, null);

        return true;
    }

    /**
     * Destinos válidos: cada ocupante de la habitación por correo y por WhatsApp; si ninguno tiene, la reserva.
     *
     * @return list<array{canal: string, destino: string, nombre: ?string}>
     */
    public function destinos(Tarjeta $tarjeta, ?int $orden = null): array
    {
        $numero = $tarjeta->reserva->num_reserva;
        $ocupantes = array_filter($this->icg->ocupantes($numero), fn (OcupanteIcg $o) => $o->linea === $tarjeta->linea && ($orden === null || $o->orden === $orden));
        $destinos = [];

        foreach ($ocupantes as $o) {
            if (ContactoIcg::correoValido($o->correo)) {
                $destinos[] = ['canal' => Envio::CORREO, 'destino' => mb_strtolower(trim($o->correo)), 'nombre' => $o->nombre];
            }

            if (ContactoIcg::telefonoValido($o->telefono)) {
                $destinos[] = ['canal' => Envio::WHATSAPP, 'destino' => ContactoIcg::limpiarTelefono($o->telefono), 'nombre' => $o->nombre];
            }
        }

        if ($destinos === [] && $orden === null && ($contacto = $this->icg->contacto($numero))) {
            if ($correo = $contacto->correo()) {
                $destinos[] = ['canal' => Envio::CORREO, 'destino' => $correo, 'nombre' => null];
            }

            if ($telefono = $contacto->telefono()) {
                $destinos[] = ['canal' => Envio::WHATSAPP, 'destino' => $telefono, 'nombre' => null];
            }
        }

        // Un mismo correo o teléfono compartido por dos ocupantes recibe un solo envío.
        $unicos = [];

        foreach ($destinos as $d) {
            $unicos[$d['canal'].'|'.$d['destino']] ??= $d;
        }

        return array_values($unicos);
    }

    /** @param  list<array{canal: string, destino: string, nombre: ?string}>  $destinos */
    public function registrarEnvios(Tarjeta $tarjeta, array $destinos, string $tipo, ?User $usuario): void
    {
        $ids = DB::transaction(function () use ($tarjeta, $destinos, $tipo, $usuario) {
            $ids = [];

            foreach ($destinos as $d) {
                $ids[] = $tarjeta->envios()->create([
                    'canal' => $d['canal'],
                    'destino_enmascarado' => $d['canal'] === Envio::CORREO ? Enmascarar::correo($d['destino']) : Enmascarar::telefono($d['destino']),
                    'destino_cifrado' => $d['destino'], 'nombre_destino' => $d['nombre'] === null ? null : mb_substr($d['nombre'], 0, 150),
                    'tipo' => $tipo, 'estado' => Envio::PENDIENTE, 'solicitado_por' => $usuario?->id,
                ])->id;
            }

            Auditor::registrar($tipo === Envio::ENVIO ? 'TICKET_ENVIADO' : 'TICKET_REENVIADO', $tarjeta, despues: [
                'codigo' => $tarjeta->codigo,
                'destinos' => array_map(fn ($d) => $d['canal'] === Envio::CORREO ? Enmascarar::correo($d['destino']) : Enmascarar::telefono($d['destino']), $destinos),
                'motivo' => $usuario ? 'Pedido en recepción' : ($tipo === Envio::ENVIO ? 'Ticket nuevo' : 'Cambiaron sus desayunos'),
            ], usuarioId: $usuario?->id);

            return $ids;
        });

        // Primer intento después de responder y fuera de la transacción; los reintentos los hace envios:procesar.
        defer(fn () => app(ProcesadorEnvios::class)->procesarVarios($ids));
    }

    /** Código y token nuevos; si el código ya existe (muy improbable), se intenta otro. */
    public function crearConCodigoUnico(array $datos): Tarjeta
    {
        for ($intento = 1; ; $intento++) {
            $codigo = Tarjeta::nuevoCodigo();

            if (Tarjeta::where('codigo', $codigo)->exists() && $intento < 10) {
                continue;
            }

            return Tarjeta::create($datos + ['codigo' => $codigo, 'token_qr' => Tarjeta::nuevoToken()]);
        }
    }
}
