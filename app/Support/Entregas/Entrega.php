<?php

namespace App\Support\Entregas;

use App\Models\Consumo;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Tarjetas\ComidasDeEntrega;
use App\Support\Tarjetas\EstadoDelDia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lectura y entrega en el restaurante (Fase 2.4, CLAUDE.md reglas 10 y 11). Desde la v0.1 (Fase 4.3) el cupo es
 * por habitación (R11) y sale de los desayunos calculados del ICG: no se consulta el ICG al entregar (S4).
 * Todo se valida en el servidor, y la entrega dentro de una transacción con la tarjeta bloqueada.
 */
class Entrega
{
    /** Lo que muestra el cajero al leer una tarjeta (QR, código escrito o lector USB). */
    public function leer(string $leido, User $cajero): Lectura
    {
        $tarjeta = $this->buscar($leido);

        if (! $tarjeta) {
            $habitacion = self::habitacionEscrita($leido);

            return $this->rechazar(EscaneoRechazado::INEXISTENTE, $habitacion !== null
                ? "La habitación {$habitacion} no tiene ticket activo."
                : 'No existe ninguna tarjeta con ese código.', $leido, null, $cajero, deLectura: true);
        }

        $estado = EstadoDelDia::de($tarjeta, CarbonImmutable::today());
        // Reserva, ocupantes y carta blanca (R21, R22): también en un rechazo, porque el aviso VIP importa más si está agotado.
        $info = app(InfoHabitacion::class)->de($tarjeta);

        if ($rechazo = $this->rechazo($tarjeta, $estado)) {
            return $this->rechazar($rechazo[0], $rechazo[1], $leido, $tarjeta, $cajero, $estado, $info, true);
        }

        return new Lectura(null, $estado->pendientesHoy === 1 ? 'Le queda 1 desayuno hoy.' : "Le quedan {$estado->pendientesHoy} desayunos hoy.", $tarjeta, $estado, habitacion: $info, deLectura: true);
    }

    /** Entrega $cantidad desayunos. Si la misma $operacion ya se registró, no repite nada. Solo USD (V0.1 R30). */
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

        $hoy = CarbonImmutable::today();
        $hotel = Hotel::actual();
        $restaurante = $cajero->restaurante;

        return DB::transaction(function () use ($tarjeta, $hoy, $hotel, $restaurante, $cantidad, $operaciones, $codigo, $cajero) {
            // Bloqueo de la tarjeta: dos cajeros a la vez nunca entregan de más (P2.4-08).
            $tarjeta = Tarjeta::with(['reserva', 'beneficiario', 'lineas.producto'])->whereKey($tarjeta->id)->lockForUpdate()->firstOrFail();

            if ($repetida = $this->yaRegistrada($tarjeta, $operaciones)) {
                return $repetida;
            }

            $estado = EstadoDelDia::de($tarjeta, $hoy);

            if ($rechazo = $this->rechazo($tarjeta, $estado)) {
                return $this->rechazar($rechazo[0], $rechazo[1], $codigo, $tarjeta, $cajero, $estado);
            }

            if ($cantidad > $estado->pendientesHoy) {
                return $this->rechazar(EscaneoRechazado::AGOTADO, "Hoy solo le queda(n) {$estado->pendientesHoy}: no se entregó nada.", $codigo, $tarjeta, $cajero, $estado);
            }

            // Cada desayuno va a la comida de su artículo del ICG: primero el régimen, después el adicional (Fase 4.7).
            $lineas = ComidasDeEntrega::lineas($tarjeta, $hoy, $cantidad);
            $periodo = Periodo::actual($hotel);
            $ahora = now();

            foreach ($operaciones as $i => $uuid) {
                $linea = $lineas[$i];
                Consumo::create([
                    'tarjeta_linea_id' => $linea->id, 'periodo_id' => $periodo->id, 'restaurante_id' => $restaurante->id,
                    'producto_id' => $linea->producto_id, 'precio_venta_usd' => $linea->precio_venta_usd, 'costo_usd' => $restaurante->costoDe($linea->producto),
                    'escaneado_por' => $cajero->id,
                    'entregado_en' => $ahora, 'escaneado_en' => $ahora, 'operacion' => $uuid,
                    'origen' => Consumo::ESCANEO, 'estado_aprobacion' => Consumo::APROBADO,
                ]);
                $linea->increment('consumidos');
            }

            $despues = EstadoDelDia::de($tarjeta, $hoy);
            $detalle = collect($lineas)->countBy(fn ($l) => $l->producto->nombre)->map(fn ($n, $nombre) => "{$n} × {$nombre}")->implode(', ');

            return new Lectura(null, "Entregado: {$detalle} · quedan {$despues->pendientesHoy} hoy · periodo {$periodo->codigo}", $tarjeta, $despues, $cantidad, $periodo->codigo);
        });
    }

    /** Acepta la dirección del QR (…/t/{token}), el token solo o el código de 6 caracteres. */
    public function buscar(string $leido): ?Tarjeta
    {
        $texto = trim($leido);

        if (preg_match('~/t/([a-f0-9]{48})/?(?:[?#].*)?$~i', $texto, $m) || preg_match('/^([a-f0-9]{48})$/i', $texto, $m)) {
            return Tarjeta::with(['reserva', 'beneficiario'])->where('token_qr', strtolower($m[1]))->first();
        }

        // Número de habitación (V0.1 R20): el ticket del ICG; si no hay, una contingencia activa de esa habitación.
        if (($habitacion = self::habitacionEscrita($texto)) !== null) {
            return Tarjeta::with(['reserva', 'beneficiario'])->where('habitacion', $habitacion)->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)
                ->whereIn('tipo', [Tarjeta::HABITACION, Tarjeta::CONTINGENCIA])
                ->orderByRaw('tipo = ? DESC', [Tarjeta::HABITACION])->orderByDesc('id')->first();
        }

        $codigo = Str::upper(preg_replace('/[\s-]+/', '', $texto));

        return preg_match('/^['.Tarjeta::ALFABETO_CODIGO.']{6}$/', $codigo) ? Tarjeta::with(['reserva', 'beneficiario'])->where('codigo', $codigo)->first() : null;
    }

    /**
     * Motivo y mensaje del rechazo, en el orden de PROPUESTA-FASE-2.4. Ticket por habitación (V0.1 Fase 4.3):
     * sale de los desayunos calculados del ICG, sin consultarlo al entregar (S4).
     *
     * @return array{0: string, 1: string}|null
     */
    private function rechazo(Tarjeta $tarjeta, EstadoDelDia $estado): ?array
    {
        $hoy = CarbonImmutable::today();
        $hotel = Hotel::actual();

        if ($tarjeta->estado === Tarjeta::ANULADA) {
            return [EscaneoRechazado::ANULADO, 'Tarjeta anulada: no se entrega.'];
        }

        if ($tarjeta->estado === Tarjeta::CONCILIADA) {
            return [EscaneoRechazado::VENCIDO, 'Ticket de contingencia conciliado: use el ticket de la habitación.'];
        }

        $sinHabitacion = ! $tarjeta->esManual() && $tarjeta->linea === null;

        if (! $tarjeta->estaActiva() || $sinHabitacion || $hoy->gt($tarjeta->valido_hasta)) {
            return [EscaneoRechazado::VENCIDO, $tarjeta->esManual() ? 'Ticket vencido: terminó su vigencia.' : 'Tarjeta vencida: la estadía terminó.'];
        }

        if ($tarjeta->estado === Tarjeta::ANULACION_SOLICITADA) {
            return [EscaneoRechazado::EN_ANULACION, 'Tarjeta en anulación: llame a recepción. No se puede entregar.'];
        }

        if ($hotel && ! $hotel->desayunoAbierto(now())) {
            return [EscaneoRechazado::FUERA_DE_HORARIO, 'Fuera del horario del desayuno ('.$hotel->horarioDesayuno().').'];
        }

        if ($estado->hoy === 0 && $tarjeta->esManual()) {
            return [EscaneoRechazado::SIN_DERECHO_HOY, $hoy->lt($tarjeta->valido_desde)
                ? 'Hoy no le corresponde: el ticket vale desde el '.$tarjeta->valido_desde->format('d/m/Y').'.'
                : 'Ya usó todos los desayunos de este ticket.'];
        }

        if ($estado->hoy === 0) {
            return [EscaneoRechazado::SIN_DERECHO_HOY, $hoy->isSameDay($tarjeta->valido_desde)
                ? 'Hoy no le corresponde desayuno: el día del check-in solo se desayuna con un adicional.'
                : 'Hoy no le corresponde desayuno a esta habitación.'];
        }

        if ($estado->pendientesHoy === 0) {
            return [EscaneoRechazado::AGOTADO, 'Ya retiró todos los desayunos de hoy.'];
        }

        return null;
    }

    /** De 1 a 5 dígitos es un número de habitación; el código tiene 6 caracteres. */
    public static function habitacionEscrita(string $leido): ?int
    {
        $texto = preg_replace('/\s+/', '', $leido);

        return preg_match('/^\d{1,5}$/', $texto) && (int) $texto > 0 ? (int) $texto : null;
    }

    private function rechazar(string $motivo, string $mensaje, string $leido, ?Tarjeta $tarjeta, User $cajero, ?EstadoDelDia $estado = null, ?array $info = null, bool $deLectura = false): Lectura
    {
        EscaneoRechazado::create([
            'codigo_leido' => mb_substr(trim($leido), 0, 100), 'motivo' => $motivo, 'tarjeta_id' => $tarjeta?->id,
            'restaurante_id' => $cajero->restaurante_id, 'usuario_id' => $cajero->id, 'momento' => now(),
        ]);

        return new Lectura($motivo, $mensaje, $tarjeta, $estado, habitacion: $info, deLectura: $deLectura);
    }

    /** Si la operación ya se registró, lo mismo que se respondió entonces (P2.4-07). */
    private function yaRegistrada(Tarjeta $tarjeta, array $operaciones): ?Lectura
    {
        $previos = Consumo::with('periodo')->whereIn('operacion', $operaciones)->get();

        if ($previos->isEmpty()) {
            return null;
        }

        $estado = EstadoDelDia::de($tarjeta, CarbonImmutable::today());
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
