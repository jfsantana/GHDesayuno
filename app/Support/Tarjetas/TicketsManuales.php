<?php

namespace App\Support\Tarjetas;

use App\Models\Beneficiario;
use App\Models\Envio;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Icg\ContactoIcg;
use App\Support\Icg\IcgGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tickets manuales (V0.1 R24 a R28, Fase 4.4): cortesía, contingencia y personal interno.
 * - Recepción crea cortesía y contingencia; el gerente, cortesía y personal interno.
 * - Se entregan por correo, WhatsApp o impreso, como decida quien lo crea.
 * - Se pagan igual que un desayuno normal y salen aparte en los tableros.
 */
class TicketsManuales
{
    /** Tipos que puede crear cada rol (R24). */
    public const PERMITIDOS = [
        User::RECEPCIONISTA => [Tarjeta::CORTESIA, Tarjeta::CONTINGENCIA],
        User::GERENTE_HOTEL => [Tarjeta::CORTESIA, Tarjeta::INTERNO],
    ];

    public function __construct(private readonly IcgGateway $icg, private readonly TicketsHabitacion $tickets, private readonly Anulacion $anulacion) {}

    /** @return list<string> */
    public static function tiposDe(User $usuario): array
    {
        return self::PERMITIDOS[$usuario->rol] ?? [];
    }

    /**
     * Crea el ticket y lo envía por los canales elegidos.
     *
     * @param  array{tipo: string, beneficiario: Beneficiario, modo_cantidad: string, cantidad: int, desde: string, hasta: string,
     *               habitacion: ?int, num_reserva: ?string, observacion: ?string, canales: list<string>, correo: ?string, telefono: ?string}  $datos
     *
     * @throws NoSePuedeEmitir
     */
    public function crear(array $datos, User $usuario): Tarjeta
    {
        $tipo = $datos['tipo'];

        if (! in_array($tipo, self::tiposDe($usuario), true)) {
            throw new NoSePuedeEmitir('Tu rol no puede crear tickets de '.mb_strtolower(Tarjeta::TIPOS[$tipo] ?? $tipo).'.');
        }

        if ($datos['beneficiario']->tipo !== Beneficiario::tipoPara($tipo) || ! $datos['beneficiario']->activo) {
            throw new NoSePuedeEmitir($tipo === Tarjeta::INTERNO
                ? 'El personal interno es para trabajadores activos del hotel.'
                : 'Elige un beneficiario externo activo.');
        }

        if ($tipo === Tarjeta::CONTINGENCIA) {
            $this->validarContingencia((int) $datos['habitacion']);
        }

        // La comida del ticket (Fase 4.8): la elegida o, si no, el desayuno.
        $producto = (isset($datos['producto_id']) ? self::comidas()->firstWhere('id', $datos['producto_id']) : null)
            ?? Producto::desayuno()
            ?? throw new NoSePuedeEmitir('Falta configurar la comida Desayuno en Administración → Comidas.');
        $destinos = $this->destinos($datos);

        $tarjeta = DB::transaction(function () use ($datos, $tipo, $producto, $usuario) {
            $tarjeta = $this->tickets->crearConCodigoUnico([
                'tipo' => $tipo, 'beneficiario_id' => $datos['beneficiario']->id,
                'modo_cantidad' => $datos['modo_cantidad'], 'cantidad' => $datos['cantidad'],
                'observacion' => filled($datos['observacion']) ? trim($datos['observacion']) : null,
                'habitacion' => $datos['habitacion'] ?: null,
                'num_reserva_declarada' => $tipo === Tarjeta::CONTINGENCIA && filled($datos['num_reserva']) ? trim($datos['num_reserva']) : null,
                'reserva_ref_id' => null, 'valido_desde' => $datos['desde'], 'valido_hasta' => $datos['hasta'], 'total_usd' => 0,
                'estado' => Tarjeta::ACTIVA, 'origen' => Tarjeta::MANUAL, 'emitida_por' => $usuario->id, 'emitida_en' => now(),
            ]);

            $tarjeta->lineas()->create([
                'producto_id' => $producto->id, 'cantidad' => null, 'consumidos' => 0, 'precio_venta_usd' => $producto->precio_venta_usd,
            ]);

            Auditor::registrar('TICKET_MANUAL_CREADO', $tarjeta, despues: [
                'codigo' => $tarjeta->codigo, 'tipo' => $tipo, 'beneficiario_id' => $datos['beneficiario']->id,
                'modo_cantidad' => $datos['modo_cantidad'], 'cantidad' => $datos['cantidad'], 'habitacion' => $tarjeta->habitacion,
                'valido_desde' => $datos['desde'], 'valido_hasta' => $datos['hasta'], 'observacion' => $tarjeta->observacion,
                'canales' => $datos['canales'],
            ], usuarioId: $usuario->id);

            return $tarjeta;
        });

        if ($destinos !== []) {
            $this->tickets->registrarEnvios($tarjeta, $destinos, Envio::ENVIO, $usuario);
        }

        return $tarjeta;
    }

    /**
     * Reenvía un ticket manual al contacto de su beneficiario.
     *
     * @throws NoSePuedeEmitir
     */
    public function reenviar(Tarjeta $tarjeta, User $usuario): int
    {
        if ($tarjeta->estado !== Tarjeta::ACTIVA) {
            throw new NoSePuedeEmitir('Solo se reenvían tickets activos.');
        }

        $b = $tarjeta->beneficiario;
        $destinos = $this->destinos(['canales' => Envio::CANALES, 'correo' => null, 'telefono' => null, 'beneficiario' => $b]);

        if ($destinos === []) {
            throw new NoSePuedeEmitir('El beneficiario no tiene correo ni teléfono válido. Corrígelo en Beneficiarios o imprime el ticket.');
        }

        $this->tickets->registrarEnvios($tarjeta, $destinos, Envio::REENVIO, $usuario);

        return count($destinos);
    }

    /** Comidas que se pueden dar en un ticket manual: las vigentes y a la venta con horario, en el orden del día. */
    public static function comidas(): Collection
    {
        $hotel = Hotel::actual();

        return Producto::vigentes()->where('activo', true)->where('hotel_id', $hotel?->id)->get()
            ->filter(fn (Producto $p) => $hotel?->horario($p->tipo) !== null)
            ->sortBy(fn (Producto $p) => [array_search($p->tipo, Producto::tipos(), true), $p->codigo])->values();
    }

    /** Vence los manuales pasado el cierre de su comida del último día de vigencia, con lo no consumido. */
    public function vencer(): int
    {
        $hoy = CarbonImmutable::today();
        $hotel = Hotel::actual();
        $n = 0;

        foreach (Tarjeta::whereIn('tipo', Tarjeta::TIPOS_MANUALES)->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)->get() as $t) {
            $hasta = CarbonImmutable::parse($t->valido_hasta->toDateString());
            $cierre = $hotel?->cierreDe(CupoHabitacion::tipoManual($t)) ?? '10:30';

            if ($hoy->gt($hasta) || ($hoy->isSameDay($hasta) && now()->format('H:i') > $cierre)) {
                [$tocaban, $entregados] = CupoHabitacion::totales($t);
                $this->anulacion->vencer($t, max(0, $tocaban - $entregados));
                $n++;
            }
        }

        return $n;
    }

    /**
     * La contingencia es para cuando el ICG no responde y la habitación no tiene su ticket (R24, R29).
     *
     * @throws NoSePuedeEmitir
     */
    private function validarContingencia(int $habitacion): void
    {
        if ($habitacion <= 0) {
            throw new NoSePuedeEmitir('La contingencia necesita el número de habitación.');
        }

        $activo = Tarjeta::where('tipo', Tarjeta::HABITACION)->where('habitacion', $habitacion)->where('estado', Tarjeta::ACTIVA)->first();

        if ($activo) {
            throw new NoSePuedeEmitir("La habitación {$habitacion} ya tiene su ticket ({$activo->codigo}): reenvíalo o imprímelo desde Buscar ticket.");
        }

        if ($this->icg->responde()) {
            throw new NoSePuedeEmitir('El ICG está respondiendo: el ticket de la habitación nace solo al hacer el check-in. La contingencia es solo para cuando el ICG no responde.');
        }
    }

    /**
     * Destinos de correo y WhatsApp: lo escrito en el momento o el contacto del beneficiario.
     *
     * @return list<array{canal: string, destino: string, nombre: ?string}>
     *
     * @throws NoSePuedeEmitir
     */
    private function destinos(array $datos): array
    {
        $b = $datos['beneficiario'];
        $destinos = [];

        if (in_array(Envio::CORREO, $datos['canales'], true)) {
            $correo = filled($datos['correo']) ? mb_strtolower(trim($datos['correo'])) : $b->correo;

            if (! ContactoIcg::correoValido($correo)) {
                throw new NoSePuedeEmitir('Para enviarlo por correo, escribe un correo válido.');
            }

            $destinos[] = ['canal' => Envio::CORREO, 'destino' => $correo, 'nombre' => $b->nombre];
        }

        if (in_array(Envio::WHATSAPP, $datos['canales'], true)) {
            $telefono = filled($datos['telefono']) ? $datos['telefono'] : $b->telefono;

            if (! ContactoIcg::telefonoValido($telefono)) {
                throw new NoSePuedeEmitir('Para enviarlo por WhatsApp, escribe un teléfono válido, con código de país.');
            }

            $destinos[] = ['canal' => Envio::WHATSAPP, 'destino' => ContactoIcg::limpiarTelefono($telefono), 'nombre' => $b->nombre];
        }

        return $destinos;
    }
}
