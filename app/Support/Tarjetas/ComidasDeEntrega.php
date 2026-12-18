<?php

namespace App\Support\Tarjetas;

use App\Models\Consumo;
use App\Models\Derecho;
use App\Models\Producto;
use App\Models\Tarjeta;
use App\Models\TarjetaLinea;
use Carbon\CarbonImmutable;

/**
 * De qué comida es cada desayuno que se entrega (V0.1 Fase 4.7). Va a la línea del ticket de esa comida.
 * - Primero el régimen de ese día; después los adicionales, el más antiguo primero (Jesús, 2026-12-18).
 * - La comida sale del artículo del ICG del derecho; se compara por el código de la comida, que se mantiene
 *   en todas sus versiones.
 * - Los tickets manuales tienen una sola línea: todo va a ella.
 * - Tipos de comida (Fase 4.8): se reparte dentro del tipo que se entrega (régimen y adicionales de ese tipo).
 */
final class ComidasDeEntrega
{
    /**
     * Una línea del ticket por desayuno, en orden. Crea la línea de una comida que el ticket aún no tenga.
     * Se llama dentro de la transacción de la entrega, con el ticket bloqueado.
     *
     * @return list<TarjetaLinea>
     */
    public static function lineas(Tarjeta $tarjeta, CarbonImmutable $dia, int $cantidad, string $tipo = Producto::DESAYUNO): array
    {
        $tarjeta->loadMissing('lineas.producto');
        $habitacion = $tarjeta->esManual() ? null : $tarjeta->habitacionIcg();

        if (! $habitacion || $cantidad <= 0) {
            return array_fill(0, max(0, $cantidad), $tarjeta->lineas->firstOrFail());
        }

        $derechos = $habitacion->derechos()->with('producto')->where('tipo', $tipo)->where('cantidad', '>', 0)->whereNotNull('producto_id')->get();
        $cupo = CupoHabitacion::de($tarjeta, $tipo);
        $codigos = [];

        // 1. El régimen que le queda hoy.
        $regimen = $derechos->first(fn (Derecho $d) => $d->origen === Derecho::REGIMEN && $d->desde?->isSameDay($dia));
        $libres = $regimen ? max(0, $cupo->regimen($dia) - $cupo->entregados($dia)) : 0;

        for ($i = 0; $i < min($cantidad, $libres); $i++) {
            $codigos[] = $regimen->producto->codigo;
        }

        // 2. Los adicionales, de la comida cargada primero.
        $usados = self::usadosPorComida($tarjeta);
        $adicionales = $derechos->filter(fn (Derecho $d) => $d->origen === Derecho::ADICIONAL && $d->desde && $d->desde->lte($dia))
            ->sortBy(fn (Derecho $d) => [$d->desde->toDateString(), $d->id]);
        $disponibles = [];

        foreach ($adicionales as $d) {
            $disponibles[$d->producto->codigo] = ($disponibles[$d->producto->codigo] ?? 0) + $d->cantidad;
        }

        foreach ($disponibles as $codigo => $n) {
            $disponibles[$codigo] = max(0, $n - ($usados[$codigo] ?? 0));
        }

        foreach ($disponibles as $codigo => $n) {
            for (; $n > 0 && count($codigos) < $cantidad; $n--) {
                $codigos[] = $codigo;
            }
        }

        // Lo que no encaje (no debería pasar: la entrega ya revisó el cupo) va a la primera comida.
        $porDefecto = $codigos[0] ?? $regimen?->producto->codigo ?? $derechos->first()?->producto->codigo;

        while (count($codigos) < $cantidad) {
            $codigos[] = $porDefecto;
        }

        return array_map(fn (?string $codigo) => self::lineaDe($tarjeta, $codigo), $codigos);
    }

    /** Desayunos ya entregados de cada comida, sumando los tickets que comparten lo entregado (R29). */
    private static function usadosPorComida(Tarjeta $tarjeta): array
    {
        $ids = collect([$tarjeta->id])->merge(Tarjeta::where('conciliada_con_id', $tarjeta->id)->pluck('id'));

        return Consumo::query()->join('productos as p', 'p.id', '=', 'consumos.producto_id')
            ->whereIn('consumos.tarjeta_linea_id', TarjetaLinea::whereIn('tarjeta_id', $ids)->pluck('id'))
            ->whereNotIn('consumos.estado_aprobacion', Consumo::NO_CUENTAN)
            ->selectRaw('p.codigo, COUNT(*) AS n')->groupBy('p.codigo')->pluck('n', 'codigo')->map(fn ($n) => (int) $n)->all();
    }

    /** La línea del ticket de esa comida; si no la tiene, se crea con la versión vigente de la comida. */
    private static function lineaDe(Tarjeta $tarjeta, ?string $codigo): TarjetaLinea
    {
        if ($codigo === null) {
            return $tarjeta->lineas->firstOrFail();
        }

        $linea = $tarjeta->lineas->first(fn (TarjetaLinea $l) => $l->producto?->codigo === $codigo);

        if ($linea) {
            return $linea;
        }

        $producto = Producto::vigentes()->where('codigo', $codigo)->where('hotel_id', $tarjeta->lineas->first()?->producto?->hotel_id ?? Producto::where('codigo', $codigo)->value('hotel_id'))->firstOrFail();
        $linea = $tarjeta->lineas()->create(['producto_id' => $producto->id, 'cantidad' => null, 'consumidos' => 0, 'precio_venta_usd' => $producto->precio_venta_usd]);
        $linea->setRelation('producto', $producto);
        $tarjeta->lineas->push($linea);

        return $linea;
    }
}
