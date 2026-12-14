<?php

namespace App\Support;

use App\Models\Categoria;
use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;

/** Lo que la caja puede vender ahora mismo en una empresa. */
final class CatalogoCaja
{
    /** Productos activos, de puestos activos, del evento indicado. */
    public static function vendibles(Evento $evento): Builder
    {
        return Producto::query()
            ->where('evento_id', $evento->id)
            ->where('activo', true)
            ->whereHas('puesto', fn (Builder $puesto) => $puesto->where('activo', true));
    }

    /**
     * `bloqueo` es `sin_evento`, `vencido` o null (se puede vender).
     * `categorias` son solo las que tienen algo que vender, en el orden elegido en el panel.
     *
     * @return array{bloqueo: ?string, evento: ?array, categorias: list<array>, productos: list<array>}
     */
    public static function para(Empresa $empresa): array
    {
        $evento = $empresa->eventoActivo()->first();
        $bloqueo = match (true) {
            ! $evento => 'sin_evento',
            $evento->estaVencido() => 'vencido',
            default => null,
        };

        $productos = $bloqueo ? collect() : self::vendibles($evento)->with(['puesto', 'categoria'])->get()
            ->sortBy([
                // Los que no tienen categoría van al final.
                fn (Producto $a, Producto $b) => ($a->categoria === null) <=> ($b->categoria === null),
                ['categoria.orden', 'asc'],
                ['categoria.nombre', 'asc'],
                ['puesto.nombre', 'asc'],
                ['nombre', 'asc'],
            ]);

        return [
            'bloqueo' => $bloqueo,
            'evento' => $evento ? ['id' => $evento->id, 'nombre' => $evento->nombre, 'tasa' => $evento->tasa_cambio] : null,
            'categorias' => $productos->pluck('categoria')->filter()->unique('id')
                ->map(fn (Categoria $categoria) => ['id' => $categoria->id, 'nombre' => $categoria->nombre])
                ->values()
                ->all(),
            'productos' => $productos
                ->map(fn (Producto $producto) => [
                    'id' => $producto->id,
                    'nombre' => $producto->nombre,
                    'puesto' => $producto->puesto->nombre,
                    'categoria' => $producto->categoria_id,
                    'precio' => $producto->precio,
                ])
                ->values()
                ->all(),
        ];
    }
}
