<?php

namespace App\Support\Entregas;

use App\Models\Consumo;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Producto;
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

        $estados = EstadoDelDia::porTipo($tarjeta, CarbonImmutable::today());
        $estado = $this->estadoAbierto($estados);
        $comidas = $this->comidas($estados);
        // Reserva, ocupantes y carta blanca (R21, R22): también en un rechazo, porque el aviso VIP importa más si está agotado.
        $info = app(InfoHabitacion::class)->de($tarjeta);

        if ($rechazo = $this->rechazo($tarjeta, $estados)) {
            return $this->rechazar($rechazo[0], $rechazo[1], $leido, $tarjeta, $cajero, $estado, $info, true, $comidas);
        }

        return new Lectura(null, $this->mensajeQuedan($estados), $tarjeta, $estado, habitacion: $info, deLectura: true, comidas: $comidas);
    }

    /**
     * Entrega comidas. $cantidad: un número (todo del primer tipo en horario que tenga cupo) o tipo => cantidad
     * (Fase 4.8: el cajero elige). Si la misma $operacion ya se registró, no repite nada. Solo USD (V0.1 R30).
     *
     * @param  int|array<string, int>  $cantidad
     */
    public function entregar(string $codigo, int|array $cantidad, string $operacion, User $cajero): Lectura
    {
        $tarjeta = $this->buscar($codigo);

        if (! $tarjeta) {
            return $this->rechazar(EscaneoRechazado::INEXISTENTE, 'No existe ninguna tarjeta con ese código.', $codigo, null, $cajero);
        }

        $pedido = is_array($cantidad) ? array_filter(array_map('intval', $cantidad), fn (int $n) => $n > 0) : null;
        $total = is_array($cantidad) ? array_sum($pedido) : $cantidad;
        $operaciones = self::operaciones($operacion, max(1, $total));

        if ($repetida = $this->yaRegistrada($tarjeta, $operaciones)) {
            return $repetida;
        }

        $hoy = CarbonImmutable::today();
        $hotel = Hotel::actual();
        $restaurante = $cajero->restaurante;

        return DB::transaction(function () use ($tarjeta, $hoy, $hotel, $restaurante, $cantidad, $pedido, $total, $operaciones, $codigo, $cajero) {
            // Bloqueo de la tarjeta: dos cajeros a la vez nunca entregan de más (P2.4-08).
            $tarjeta = Tarjeta::with(['reserva', 'beneficiario', 'lineas.producto'])->whereKey($tarjeta->id)->lockForUpdate()->firstOrFail();

            if ($repetida = $this->yaRegistrada($tarjeta, $operaciones)) {
                return $repetida;
            }

            $estados = EstadoDelDia::porTipo($tarjeta, $hoy);
            $estado = $this->estadoAbierto($estados);

            if ($rechazo = $this->rechazo($tarjeta, $estados)) {
                return $this->rechazar($rechazo[0], $rechazo[1], $codigo, $tarjeta, $cajero, $estado);
            }

            $abiertos = $this->abiertos($estados);
            // Un número solo: todo va al primer tipo en horario que tenga cupo (como antes de la 4.8).
            $pedido ??= [(array_key_first(array_filter($abiertos, fn (EstadoDelDia $e) => $e->pendientesHoy > 0)) ?? array_key_first($abiertos)) => (int) $cantidad];

            if ($total <= 0 || $pedido === []) {
                return $this->rechazar(EscaneoRechazado::AGOTADO, 'Elige cuántas comidas entregar: no se entregó nada.', $codigo, $tarjeta, $cajero, $estado);
            }

            foreach ($pedido as $tipo => $n) {
                if (! isset($abiertos[$tipo])) {
                    $horario = $hotel?->textoHorario($tipo);

                    return $this->rechazar(EscaneoRechazado::FUERA_DE_HORARIO, Producto::etiquetaTipo($tipo).': fuera de su horario'.($horario ? " ({$horario})" : '').'. No se entregó nada.', $codigo, $tarjeta, $cajero, $estado);
                }

                if ($n > $abiertos[$tipo]->pendientesHoy) {
                    $quedan = $abiertos[$tipo]->pendientesHoy;
                    $mensaje = count($estados) === 1
                        ? "Hoy solo le queda(n) {$quedan}: no se entregó nada."
                        : 'Hoy solo le queda(n) '.Producto::nombreTipo($tipo, $quedan).': no se entregó nada.';

                    return $this->rechazar(EscaneoRechazado::AGOTADO, $mensaje, $codigo, $tarjeta, $cajero, $estado);
                }
            }

            // Cada comida va a la de su artículo del ICG: dentro de cada tipo, primero el régimen y después el adicional (4.7).
            $lineas = [];

            foreach (Producto::tipos() as $tipo) {
                if (($pedido[$tipo] ?? 0) > 0) {
                    array_push($lineas, ...ComidasDeEntrega::lineas($tarjeta, $hoy, $pedido[$tipo], $tipo));
                }
            }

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

            $despues = EstadoDelDia::porTipo($tarjeta, $hoy);
            $detalle = collect($lineas)->countBy(fn ($l) => $l->producto->nombre)->map(fn ($n, $nombre) => "{$n} × {$nombre}")->implode(', ');
            $quedan = $this->estadoAbierto($despues)->pendientesHoy;

            return new Lectura(null, "Entregado: {$detalle} · quedan {$quedan} hoy · periodo {$periodo->codigo}", $tarjeta, $this->estadoAbierto($despues), $total, $periodo->codigo, comidas: $this->comidas($despues));
        });
    }

    /**
     * Los tipos del ticket que están en su horario ahora.
     *
     * @param  array<string, EstadoDelDia>  $estados
     * @return array<string, EstadoDelDia>
     */
    private function abiertos(array $estados): array
    {
        $hotel = Hotel::actual();

        return array_filter($estados, fn (EstadoDelDia $e, string $tipo) => ! $hotel || $hotel->abierto($tipo, now()), ARRAY_FILTER_USE_BOTH);
    }

    /** Lo de hoy sumando los tipos en horario; si ninguno lo está, todos (para mostrar lo del día). */
    private function estadoAbierto(array $estados): EstadoDelDia
    {
        $abiertos = $this->abiertos($estados);

        return EstadoDelDia::sumar(array_values($abiertos ?: $estados));
    }

    /** @return list<array<string, mixed>> Una fila por tipo para la caja (Fase 4.8). */
    private function comidas(array $estados): array
    {
        $hotel = Hotel::actual();

        return array_values(array_map(fn (EstadoDelDia $e) => [
            'tipo' => $e->tipo,
            'nombre' => Producto::etiquetaTipo($e->tipo),
            'horario' => $hotel?->textoHorario($e->tipo),
            'abierto' => ! $hotel || $hotel->abierto($e->tipo, now()),
            'tocan' => $e->hoy,
            'entregados' => $e->entregadosHoy,
            'quedan' => $e->pendientesHoy,
            'adicionales' => $e->adicionalesHoy,
        ], $estados));
    }

    /** "Le quedan 2 desayunos hoy." o, con varios tipos en horario, "Le quedan hoy: 2 desayunos, 1 almuerzo." */
    private function mensajeQuedan(array $estados): string
    {
        $abiertos = array_values($this->abiertos($estados));

        if (count($abiertos) === 1) {
            $n = $abiertos[0]->pendientesHoy;

            return ($n === 1 ? 'Le queda ' : 'Le quedan ').$abiertos[0]->nombre($n).' hoy.';
        }

        $partes = array_map(fn (EstadoDelDia $e) => $e->nombre($e->pendientesHoy), array_filter($abiertos, fn (EstadoDelDia $e) => $e->pendientesHoy > 0));

        return 'Le quedan hoy: '.implode(', ', $partes).'.';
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
     * sale de los derechos calculados del ICG, sin consultarlo al entregar (S4).
     * Fase 4.8: "fuera de horario" solo si ningún tipo del ticket está en su horario; lo demás, con los tipos en horario.
     *
     * @param  array<string, EstadoDelDia>  $estados
     * @return array{0: string, 1: string}|null
     */
    private function rechazo(Tarjeta $tarjeta, array $estados): ?array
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

        $abiertos = $this->abiertos($estados);

        if ($hotel && $abiertos === []) {
            return [EscaneoRechazado::FUERA_DE_HORARIO, $this->fueraDeHorario(array_keys($estados), $hotel)];
        }

        $estado = EstadoDelDia::sumar(array_values($abiertos));
        $soloDesayuno = array_keys($estados) === [Producto::DESAYUNO];

        if ($estado->hoy === 0 && $tarjeta->esManual()) {
            return [EscaneoRechazado::SIN_DERECHO_HOY, $hoy->lt($tarjeta->valido_desde)
                ? 'Hoy no le corresponde: el ticket vale desde el '.$tarjeta->valido_desde->format('d/m/Y').'.'
                : ($soloDesayuno ? 'Ya usó todos los desayunos de este ticket.' : 'Ya usó todas las comidas de este ticket.')];
        }

        if ($estado->hoy === 0) {
            return [EscaneoRechazado::SIN_DERECHO_HOY, match (true) {
                ! $soloDesayuno => 'Hoy no le corresponde ninguna comida en este horario.',
                $hoy->isSameDay($tarjeta->valido_desde) => 'Hoy no le corresponde desayuno: el día del check-in solo se desayuna con un adicional.',
                default => 'Hoy no le corresponde desayuno a esta habitación.',
            }];
        }

        if ($estado->pendientesHoy === 0) {
            return [EscaneoRechazado::AGOTADO, $soloDesayuno ? 'Ya retiró todos los desayunos de hoy.' : 'Ya retiró todas las comidas de hoy en este horario.'];
        }

        return null;
    }

    /** "Fuera del horario del desayuno (de 06:30 a 10:30)." o, con varios tipos, cada uno con su horario. */
    private function fueraDeHorario(array $tipos, Hotel $hotel): string
    {
        if (count($tipos) === 1) {
            $tipo = $tipos[0];
            $de = Producto::delTipo($tipo);
            $horario = $hotel->textoHorario($tipo);

            return "Fuera del horario {$de}".($horario ? " ({$horario})" : '').'.';
        }

        return 'Fuera del horario de sus comidas ('.implode('; ', array_map(fn (string $t) => Producto::singular($t).' '.($hotel->textoHorario($t) ?? 'sin horario'), $tipos)).').';
    }

    /** De 1 a 5 dígitos es un número de habitación; el código tiene 6 caracteres. */
    public static function habitacionEscrita(string $leido): ?int
    {
        $texto = preg_replace('/\s+/', '', $leido);

        return preg_match('/^\d{1,5}$/', $texto) && (int) $texto > 0 ? (int) $texto : null;
    }

    private function rechazar(string $motivo, string $mensaje, string $leido, ?Tarjeta $tarjeta, User $cajero, ?EstadoDelDia $estado = null, ?array $info = null, bool $deLectura = false, array $comidas = []): Lectura
    {
        EscaneoRechazado::create([
            'codigo_leido' => mb_substr(trim($leido), 0, 100), 'motivo' => $motivo, 'tarjeta_id' => $tarjeta?->id,
            'restaurante_id' => $cajero->restaurante_id, 'usuario_id' => $cajero->id, 'momento' => now(),
        ]);

        return new Lectura($motivo, $mensaje, $tarjeta, $estado, habitacion: $info, deLectura: $deLectura, comidas: $comidas);
    }

    /** Si la operación ya se registró, lo mismo que se respondió entonces (P2.4-07). */
    private function yaRegistrada(Tarjeta $tarjeta, array $operaciones): ?Lectura
    {
        $previos = Consumo::with('periodo')->whereIn('operacion', $operaciones)->get();

        if ($previos->isEmpty()) {
            return null;
        }

        $estados = EstadoDelDia::porTipo($tarjeta, CarbonImmutable::today());
        $estado = $this->estadoAbierto($estados);
        $periodo = $previos->first()->periodo->codigo;

        return new Lectura(null, "Ya estaba entregado: {$previos->count()} · quedan {$estado->pendientesHoy} hoy · periodo {$periodo}", $tarjeta, $estado, $previos->count(), $periodo, comidas: $this->comidas($estados));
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
