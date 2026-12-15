<?php

namespace App\Support\Entregas;

use App\Models\Consumo;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\ReservaRef;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use App\Support\Icg\ReservaIcg;
use App\Support\Tarjetas\EstadoDelDia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lectura y entrega en el restaurante (Fase 2.4, CLAUDE.md reglas 7d, 10 y 11, DECISIONES §2.20).
 * Todo se valida en el servidor, y la entrega dentro de una transacción con la tarjeta bloqueada.
 */
class Entrega
{
    public function __construct(
        private readonly IcgGateway $icg,
        private readonly TasaDelDia $tasas,
    ) {}

    /** Lo que muestra el cajero al leer una tarjeta (QR, código escrito o lector USB). */
    public function leer(string $leido, User $cajero): Lectura
    {
        $tarjeta = $this->buscar($leido);

        if (! $tarjeta) {
            return $this->rechazar(EscaneoRechazado::INEXISTENTE, 'No existe ninguna tarjeta con ese código.', $leido, null, $cajero);
        }

        [$reserva, $deFoto] = $this->reserva($tarjeta);
        $estado = EstadoDelDia::de($tarjeta, $reserva, CarbonImmutable::today(), $deFoto);

        if ($rechazo = $this->rechazo($tarjeta, $reserva, $estado)) {
            return $this->rechazar($rechazo[0], $rechazo[1], $leido, $tarjeta, $cajero, $estado);
        }

        return new Lectura(null, $estado->pendientesHoy === 1 ? 'Le queda 1 desayuno hoy.' : "Le quedan {$estado->pendientesHoy} desayunos hoy.", $tarjeta, $estado);
    }

    /**
     * Entrega $cantidad desayunos. Si la misma $operacion ya se registró, no repite nada.
     *
     * @throws SinTasa
     */
    public function entregar(string $codigo, int $cantidad, string $operacion, User $cajero): Lectura
    {
        $tarjeta = $this->buscar($codigo);

        if (! $tarjeta) {
            return $this->rechazar(EscaneoRechazado::INEXISTENTE, 'No existe ninguna tarjeta con ese código.', $codigo, null, $cajero);
        }

        $operaciones = self::operaciones($operacion, $cantidad);

        if ($repetida = $this->yaRegistrada($tarjeta, $operaciones)) {
            return $repetida;
        }

        [$reserva, $deFoto] = $this->reserva($tarjeta);
        $hoy = CarbonImmutable::today();
        $tasa = $this->tasas->para($hoy);
        $hotel = Hotel::actual();
        $restaurante = $cajero->restaurante;

        return DB::transaction(function () use ($tarjeta, $reserva, $deFoto, $hoy, $tasa, $hotel, $restaurante, $cantidad, $operaciones, $codigo, $cajero) {
            // Bloqueo de la tarjeta: dos cajeros a la vez nunca entregan de más (P2.4-08).
            $tarjeta = Tarjeta::with(['reserva', 'lineas.producto'])->whereKey($tarjeta->id)->lockForUpdate()->firstOrFail();

            if ($repetida = $this->yaRegistrada($tarjeta, $operaciones)) {
                return $repetida;
            }

            $estado = EstadoDelDia::de($tarjeta, $reserva, $hoy, $deFoto);

            if ($rechazo = $this->rechazo($tarjeta, $reserva, $estado)) {
                return $this->rechazar($rechazo[0], $rechazo[1], $codigo, $tarjeta, $cajero, $estado);
            }

            if ($cantidad > $estado->pendientesHoy) {
                return $this->rechazar(EscaneoRechazado::AGOTADO, "Hoy solo le queda(n) {$estado->pendientesHoy}: no se entregó nada.", $codigo, $tarjeta, $cajero, $estado);
            }

            $linea = $tarjeta->lineas->firstOrFail();
            $periodo = Periodo::actual($hotel);
            $costo = $restaurante->costoDe($linea->producto);
            $ahora = now();

            foreach ($operaciones as $uuid) {
                Consumo::create([
                    'tarjeta_linea_id' => $linea->id, 'periodo_id' => $periodo->id, 'restaurante_id' => $restaurante->id,
                    'producto_id' => $linea->producto_id, 'precio_venta_usd' => $linea->precio_venta_usd, 'costo_usd' => $costo,
                    'tasa_id' => $tasa->id, 'costo_bs' => self::bolivares($costo, (string) $tasa->tasa), 'escaneado_por' => $cajero->id,
                    'entregado_en' => $ahora, 'escaneado_en' => $ahora, 'operacion' => $uuid,
                    'origen' => Consumo::ESCANEO, 'estado_aprobacion' => Consumo::APROBADO,
                ]);
            }

            $linea->increment('consumidos', $cantidad);
            $despues = EstadoDelDia::de($tarjeta, $reserva, $hoy, $deFoto);
            $nombre = $linea->producto->nombre;

            return new Lectura(null, "Entregado: {$cantidad} × {$nombre} · quedan {$despues->pendientesHoy} hoy · periodo {$periodo->codigo}", $tarjeta, $despues, $cantidad, $periodo->codigo);
        });
    }

    /** Acepta la dirección del QR (…/t/{token}), el token solo o el código de 6 caracteres. */
    public function buscar(string $leido): ?Tarjeta
    {
        $texto = trim($leido);

        if (preg_match('~/t/([a-f0-9]{48})/?(?:[?#].*)?$~i', $texto, $m) || preg_match('/^([a-f0-9]{48})$/i', $texto, $m)) {
            return Tarjeta::with('reserva')->where('token_qr', strtolower($m[1]))->first();
        }

        $codigo = Str::upper(preg_replace('/[\s-]+/', '', $texto));

        return preg_match('/^['.Tarjeta::ALFABETO_CODIGO.']{6}$/', $codigo) ? Tarjeta::with('reserva')->where('codigo', $codigo)->first() : null;
    }

    /** Costo en Bs = costo USD × tasa, redondeado a 2 decimales, con enteros para no perder centavos. */
    public static function bolivares(string $costoUsd, string $tasa): string
    {
        [$entero, $decimales] = array_pad(explode('.', $tasa), 2, '');
        $tasaEscalada = (int) ($entero.str_pad(substr($decimales, 0, 8), 8, '0'));
        $centavos = (int) round(((float) $costoUsd) * 100);
        $bs = intdiv($centavos * $tasaEscalada + 50_000_000, 100_000_000);

        return intdiv($bs, 100).'.'.str_pad((string) ($bs % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * El ICG en línea (regla 7d); si tarda o falla, la última lectura guardada.
     *
     * @return array{0: ?ReservaIcg, 1: bool}
     */
    private function reserva(Tarjeta $tarjeta): array
    {
        try {
            $reserva = $this->icg->buscarReserva($tarjeta->reserva->num_reserva);
        } catch (IcgNoDisponible) {
            $reserva = null;
        }

        if ($reserva) {
            ReservaRef::fotografiar($reserva);

            return [$reserva, false];
        }

        return [$tarjeta->reserva->comoReservaIcg(), true];
    }

    /** @return array{0: string, 1: string}|null Motivo y mensaje, en el orden de PROPUESTA-FASE-2.4. */
    private function rechazo(Tarjeta $tarjeta, ?ReservaIcg $reserva, EstadoDelDia $estado): ?array
    {
        $hoy = CarbonImmutable::today();
        $hotel = Hotel::actual();

        if ($tarjeta->estado === Tarjeta::ANULADA || $reserva?->estaAnulada()) {
            return [EscaneoRechazado::ANULADO, 'Tarjeta anulada: no se entrega.'];
        }

        if (! $tarjeta->estaActiva() || $reserva?->terminoEstadia($hoy, $estado->hoyCerrado) || ($estado->hoy === 0 && $hoy->gt($tarjeta->valido_hasta))) {
            return [EscaneoRechazado::VENCIDO, 'Tarjeta vencida: la estadía terminó.'];
        }

        if ($tarjeta->estado === Tarjeta::ANULACION_SOLICITADA) {
            return [EscaneoRechazado::EN_ANULACION, 'Tarjeta en anulación: llame a recepción. No se puede entregar.'];
        }

        if ($hotel && ! $hotel->desayunoAbierto(now())) {
            return [EscaneoRechazado::FUERA_DE_HORARIO, 'Fuera del horario del desayuno ('.$hotel->horarioDesayuno().').'];
        }

        if ($estado->hoy === 0) {
            return [EscaneoRechazado::SIN_DERECHO_HOY, 'Hoy no le corresponde desayuno: '.lcfirst($reserva?->motivoSinServicio($hoy) ?? 'sin habitaciones con desayuno.')];
        }

        if ($estado->pendientesHoy === 0) {
            return [EscaneoRechazado::AGOTADO, 'Ya retiró todos los desayunos de hoy.'];
        }

        return null;
    }

    private function rechazar(string $motivo, string $mensaje, string $leido, ?Tarjeta $tarjeta, User $cajero, ?EstadoDelDia $estado = null): Lectura
    {
        EscaneoRechazado::create([
            'codigo_leido' => mb_substr(trim($leido), 0, 100), 'motivo' => $motivo, 'tarjeta_id' => $tarjeta?->id,
            'restaurante_id' => $cajero->restaurante_id, 'usuario_id' => $cajero->id, 'momento' => now(),
        ]);

        return new Lectura($motivo, $mensaje, $tarjeta, $estado);
    }

    /** Si la operación ya se registró, lo mismo que se respondió entonces (P2.4-07). */
    private function yaRegistrada(Tarjeta $tarjeta, array $operaciones): ?Lectura
    {
        $previos = Consumo::with('periodo')->whereIn('operacion', $operaciones)->get();

        if ($previos->isEmpty()) {
            return null;
        }

        [$reserva, $deFoto] = [$tarjeta->reserva->comoReservaIcg(), true];
        $estado = EstadoDelDia::de($tarjeta, $reserva, CarbonImmutable::today(), $deFoto);
        $periodo = $previos->first()->periodo->codigo;

        return new Lectura(null, "Ya estaba entregado: {$previos->count()} · quedan {$estado->pendientesHoy} hoy · periodo {$periodo}", $tarjeta, $estado, $previos->count(), $periodo);
    }

    /** Un uuid por desayuno: el primero es el de la operación y los demás se derivan de él. */
    private static function operaciones(string $operacion, int $cantidad): array
    {
        return array_map(fn (int $i) => $i === 0 ? $operacion : self::uuidDerivado($operacion, $i), range(0, $cantidad - 1));
    }

    private static function uuidDerivado(string $base, int $indice): string
    {
        $h = md5($base.'#'.$indice);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-5'.substr($h, 13, 3).'-'.dechex(8 + (hexdec($h[16]) & 3)).substr($h, 17, 3).'-'.substr($h, 20, 12);
    }
}
