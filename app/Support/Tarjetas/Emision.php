<?php

namespace App\Support\Tarjetas;

use App\Models\ContactoCambio;
use App\Models\Envio;
use App\Models\Producto;
use App\Models\ReservaRef;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Enmascarar;
use App\Support\Envios\ProcesadorEnvios;
use App\Support\Icg\ContactoIcg;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Icg\ReservaIcg;
use App\Support\Icg\ReservaInexistente;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * Emisión y reenvío de la tarjeta de desayunos en recepción (CLAUDE.md regla 5, DECISIONES §2.17).
 * El sistema no vende: la tarjeta da derecho a los desayunos que calcula la regla DI cada día.
 */
class Emision
{
    public function __construct(private readonly IcgGateway $icg) {}

    /**
     * Lee la reserva y su contacto en el ICG.
     *
     * @return array{reserva: ReservaIcg, contacto: ?ContactoIcg, tarjeta: ?Tarjeta}
     *
     * @throws NoSePuedeEmitir si no existe
     * @throws IcgNoDisponible
     */
    public function consultar(string $numero): array
    {
        $reserva = $this->icg->buscarReserva($numero) ?? throw new NoSePuedeEmitir("La reserva {$numero} no existe en el ICG.");

        return [
            'reserva' => $reserva,
            'contacto' => $this->icg->contacto($numero),
            'tarjeta' => $this->tarjetaActiva($reserva->numero),
        ];
    }

    public function tarjetaActiva(string $numero): ?Tarjeta
    {
        return Tarjeta::query()
            ->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)
            ->whereHas('reserva', fn ($q) => $q->where('num_reserva', $numero))
            ->first();
    }

    /**
     * Emite la tarjeta. $telefono y $correo son los que recepción escribió (null = usar el del ICG).
     *
     * @throws NoSePuedeEmitir
     * @throws IcgNoDisponible
     */
    public function emitir(string $numero, ?string $telefono, ?string $correo, bool $guardarEnIcg, User $usuario): Tarjeta
    {
        ['reserva' => $reserva, 'contacto' => $contacto, 'tarjeta' => $activa] = $this->consultar($numero);
        $hoy = CarbonImmutable::today();

        if ($activa) {
            throw new NoSePuedeEmitir('La reserva ya tiene una tarjeta activa. Puedes reenviarla.');
        }

        if ($motivo = $reserva->motivoSinServicio($hoy)) {
            throw new NoSePuedeEmitir($motivo);
        }

        $producto = Producto::desayuno() ?? throw new NoSePuedeEmitir('Falta configurar la comida Desayuno en Administración → Comidas.');
        [$telefono, $correo] = $this->contactoFinal($reserva->numero, $contacto, $telefono, $correo, $guardarEnIcg, $usuario);
        [$desde, $hasta] = $reserva->vigencia($hoy);

        try {
            $tarjeta = DB::transaction(function () use ($reserva, $producto, $desde, $hasta, $usuario, $telefono, $correo) {
                $ref = ReservaRef::fotografiar($reserva);

                $tarjeta = $this->crearConCodigoUnico([
                    'reserva_ref_id' => $ref->id, 'valido_desde' => $desde, 'valido_hasta' => $hasta, 'total_usd' => 0,
                    'estado' => Tarjeta::ACTIVA, 'origen' => Tarjeta::RECEPCION, 'emitida_por' => $usuario->id, 'emitida_en' => now(),
                ]);

                $tarjeta->lineas()->create([
                    'producto_id' => $producto->id, 'cantidad' => null, 'consumidos' => 0, 'precio_venta_usd' => $producto->precio_venta_usd,
                ]);

                $this->registrarEnvios($tarjeta, $telefono, $correo, Envio::ENVIO, $usuario);

                Auditor::registrar('TARJETA_EMITIDA', $tarjeta, despues: [
                    'codigo' => $tarjeta->codigo, 'num_reserva' => $reserva->numero, 'valido_desde' => $desde->toDateString(),
                    'valido_hasta' => $hasta->toDateString(), 'habitaciones' => $reserva->habitaciones($this->hoy()),
                    'personas_por_dia' => $reserva->personasConDerecho($this->hoy()),
                    'telefono' => Enmascarar::telefono($telefono), 'correo' => Enmascarar::correo($correo),
                ], usuarioId: $usuario->id);

                return $tarjeta;
            });
        } catch (UniqueConstraintViolationException) {
            // Otra emisión para la misma reserva ganó la carrera (índice único de tarjeta activa).
            throw new NoSePuedeEmitir('La reserva ya tiene una tarjeta activa. Puedes reenviarla.');
        }

        $this->enviarDespues($tarjeta, Envio::ENVIO);

        return $tarjeta;
    }

    /**
     * Reenvía la misma tarjeta (mismo código y QR) por correo y WhatsApp.
     *
     * @throws NoSePuedeEmitir
     * @throws IcgNoDisponible
     */
    public function reenviar(Tarjeta $tarjeta, ?string $telefono, ?string $correo, bool $guardarEnIcg, User $usuario): void
    {
        if ($tarjeta->estado !== Tarjeta::ACTIVA) {
            throw new NoSePuedeEmitir('Solo se reenvían tarjetas activas.');
        }

        $numero = $tarjeta->reserva->num_reserva;
        ['reserva' => $reserva, 'contacto' => $contacto] = $this->consultar($numero);

        if ($motivo = $reserva->motivoSinServicio($this->hoy())) {
            throw new NoSePuedeEmitir($motivo);
        }

        [$telefono, $correo] = $this->contactoFinal($numero, $contacto, $telefono, $correo, $guardarEnIcg, $usuario);
        [$desde, $hasta] = $reserva->vigencia($this->hoy());

        DB::transaction(function () use ($tarjeta, $reserva, $desde, $hasta, $telefono, $correo, $usuario) {
            ReservaRef::fotografiar($reserva);
            $antes = ['valido_desde' => $tarjeta->valido_desde->toDateString(), 'valido_hasta' => $tarjeta->valido_hasta->toDateString()];
            // La vigencia toma siempre la del ICG (regla 7f); lo consumido no cambia.
            $tarjeta->update(['valido_desde' => $desde, 'valido_hasta' => $hasta]);
            $this->registrarEnvios($tarjeta, $telefono, $correo, Envio::REENVIO, $usuario);

            Auditor::registrar('TARJETA_REENVIADA', $tarjeta, antes: $antes, despues: [
                'valido_desde' => $desde->toDateString(), 'valido_hasta' => $hasta->toDateString(),
                'telefono' => Enmascarar::telefono($telefono), 'correo' => Enmascarar::correo($correo),
            ], usuarioId: $usuario->id);
        });

        $this->enviarDespues($tarjeta, Envio::REENVIO);
    }

    /**
     * Contacto con el que se envía: lo escrito por recepción o, si no escribió nada, el del ICG.
     * Lo escrito se guarda en el ICG (si $guardarEnIcg) y queda en contacto_cambios, enmascarado.
     *
     * @return array{0: string, 1: string}
     */
    private function contactoFinal(string $numero, ?ContactoIcg $icg, ?string $telefono, ?string $correo, bool $guardarEnIcg, User $usuario): array
    {
        $telefono = blank($telefono) ? null : ContactoIcg::limpiarTelefono($telefono);
        $correo = blank($correo) ? null : mb_strtolower(trim($correo));

        if ($telefono !== null && ! ContactoIcg::telefonoValido($telefono)) {
            throw new NoSePuedeEmitir('El teléfono no es válido: escribe al menos 7 dígitos, con código de país.');
        }

        if ($correo !== null && ! ContactoIcg::correoValido($correo)) {
            throw new NoSePuedeEmitir('El correo no es válido.');
        }

        $finalTelefono = $telefono ?? $icg?->telefono();
        $finalCorreo = $correo ?? $icg?->correo();

        if ($finalTelefono === null || $finalCorreo === null) {
            throw new NoSePuedeEmitir('Falta el '.($finalTelefono === null ? 'teléfono (WhatsApp)' : 'correo').' del huésped: escríbelo para poder enviar la tarjeta.');
        }

        $cambios = array_filter([
            ContactoCambio::TELEFONO => $telefono !== null && $telefono !== $icg?->telefono() ? [$icg?->telefono(), $telefono] : null,
            ContactoCambio::CORREO => $correo !== null && $correo !== $icg?->correo() ? [$icg?->correo(), $correo] : null,
        ]);

        if ($cambios === []) {
            return [$finalTelefono, $finalCorreo];
        }

        if ($guardarEnIcg) {
            try {
                $this->icg->actualizarContacto(
                    $numero,
                    isset($cambios[ContactoCambio::TELEFONO]) ? $telefono : null,
                    isset($cambios[ContactoCambio::CORREO]) ? $correo : null,
                );
            } catch (IcgNoDisponible|ReservaInexistente) {
                throw NoSePuedeEmitir::contactoNoGuardado();
            }
        }

        foreach ($cambios as $campo => [$antes, $despues]) {
            $enmascarar = $campo === ContactoCambio::TELEFONO ? Enmascarar::telefono(...) : Enmascarar::correo(...);
            ContactoCambio::create([
                'num_reserva' => $numero, 'campo' => $campo, 'valor_antes_enmascarado' => $enmascarar($antes),
                'valor_despues_enmascarado' => $enmascarar($despues), 'usuario_id' => $usuario->id, 'escrito_en_icg' => $guardarEnIcg,
            ]);
        }

        return [$finalTelefono, $finalCorreo];
    }

    private function registrarEnvios(Tarjeta $tarjeta, string $telefono, string $correo, string $tipo, User $usuario): void
    {
        foreach ([Envio::CORREO => [$correo, Enmascarar::correo($correo)], Envio::WHATSAPP => [$telefono, Enmascarar::telefono($telefono)]] as $canal => [$destino, $enmascarado]) {
            $tarjeta->envios()->create([
                'canal' => $canal, 'destino_enmascarado' => $enmascarado, 'destino_cifrado' => $destino,
                'tipo' => $tipo, 'estado' => Envio::PENDIENTE, 'solicitado_por' => $usuario->id,
            ]);
        }
    }

    /**
     * Primer intento de los envíos recién creados, después de responder a recepción y fuera de la
     * transacción (CLAUDE.md, Seguridad 5). Si falla, los reintentos los hace envios:procesar.
     */
    private function enviarDespues(Tarjeta $tarjeta, string $tipo): void
    {
        $ids = $tarjeta->envios()->where('estado', Envio::PENDIENTE)->where('tipo', $tipo)->whereNull('proximo_intento_en')->pluck('id')->all();

        defer(fn () => app(ProcesadorEnvios::class)->procesarVarios($ids));
    }

    /** Código y token nuevos; si el código ya existe (muy improbable), se intenta otro. */
    private function crearConCodigoUnico(array $datos): Tarjeta
    {
        for ($intento = 1; ; $intento++) {
            $codigo = Tarjeta::nuevoCodigo();

            if (Tarjeta::where('codigo', $codigo)->exists() && $intento < 10) {
                continue;
            }

            return Tarjeta::create($datos + ['codigo' => $codigo, 'token_qr' => Tarjeta::nuevoToken()]);
        }
    }

    private function hoy(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }
}
