<?php

namespace App\Support;

use App\Models\Evento;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\Tarjeta;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cifras de cierre de un evento. Las usan el panel y el CSV, para que siempre coincidan.
 * Los importes van en centavos de dólar.
 */
final class CierreEvento
{
    public function __construct(public readonly Evento $evento) {}

    /** Equivalente en bolívares (céntimos) con la tasa actual del evento. */
    public function enBolivares(int $centavos): int
    {
        return Dinero::aBolivares($centavos, $this->evento->tasa_cambio);
    }

    /** @return array{recaudado: int, pagos: int} */
    public function totales(): array
    {
        $fila = $this->pagos()->selectRaw('count(*) as n, coalesce(sum(pagos.monto), 0) as total')->first();

        return ['recaudado' => Dinero::centavos($fila->total), 'pagos' => (int) $fila->n];
    }

    /** @return Collection<string, int> Tarjetas por estado. */
    public function tarjetas(): Collection
    {
        $conteo = $this->evento->tarjetas()->toBase()->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');

        return collect(array_keys(Tarjeta::ETIQUETAS_ESTADO))
            ->mapWithKeys(fn (string $estado) => [$estado => (int) ($conteo[$estado] ?? 0)]);
    }

    /** @return Collection<int, array{metodo: string, nombre: string, pagos: int, total: int}> Los cuatro métodos, aunque estén en cero. */
    public function porMetodo(): Collection
    {
        $filas = $this->pagos()
            ->selectRaw('pagos.metodo_pago as metodo, count(*) as n, sum(pagos.monto) as total')
            ->groupBy('pagos.metodo_pago')
            ->get()
            ->keyBy('metodo');

        return collect(Pago::METODOS)->map(fn (string $nombre, string $metodo) => [
            'metodo' => $metodo,
            'nombre' => $nombre,
            'pagos' => (int) ($filas[$metodo]->n ?? 0),
            'total' => Dinero::centavos($filas[$metodo]->total ?? 0),
        ])->values();
    }

    /** @return Collection<int, array{nombre: string, usuario: string, pagos: int, total: int}> */
    public function porCajero(): Collection
    {
        return $this->pagos()
            ->join('users', 'users.id', '=', 'pagos.usuario_id')
            ->selectRaw('users.id, users.name, users.usuario, count(*) as n, sum(pagos.monto) as total')
            ->groupBy('users.id', 'users.name', 'users.usuario')
            ->orderBy('users.name')
            ->get()
            ->map(fn (object $fila) => [
                'nombre' => $fila->name,
                'usuario' => $fila->usuario,
                'pagos' => (int) $fila->n,
                'total' => Dinero::centavos($fila->total),
            ]);
    }

    /**
     * Inventario por puesto y producto. Las tarjetas anuladas no cuentan: ya no se van a entregar.
     *
     * @return Collection<int, array{puesto: string, producto: string, vendidos: int, entregados: int, pendientes: int, importe: int}>
     */
    public function porProducto(): Collection
    {
        $sumas = DB::table('venta_items')
            ->join('tarjetas', 'tarjetas.codigo', '=', 'venta_items.tarjeta_codigo')
            ->where('tarjetas.evento_id', $this->evento->id)
            ->where('tarjetas.estado', '!=', 'anulada')
            ->selectRaw('venta_items.producto_id, sum(venta_items.cantidad_comprada) as vendidos, sum(venta_items.cantidad_retirada) as entregados, sum(venta_items.cantidad_comprada * venta_items.precio_unitario) as importe')
            ->groupBy('venta_items.producto_id')
            ->get()
            ->keyBy('producto_id');

        return $this->evento->productos()->with('puesto')->get()
            ->sortBy(fn (Producto $producto) => [$producto->puesto->nombre, $producto->nombre])
            ->map(function (Producto $producto) use ($sumas) {
                $fila = $sumas->get($producto->id);
                $vendidos = (int) ($fila->vendidos ?? 0);
                $entregados = (int) ($fila->entregados ?? 0);

                return [
                    'puesto' => $producto->puesto->nombre,
                    'producto' => $producto->nombre,
                    'vendidos' => $vendidos,
                    'entregados' => $entregados,
                    'pendientes' => $vendidos - $entregados,
                    'importe' => Dinero::centavos($fila->importe ?? 0),
                ];
            })
            ->values();
    }

    /** Cada pago registrado, del más antiguo al más reciente. */
    public function detallePagos(): Collection
    {
        return $this->pagos()
            ->join('users', 'users.id', '=', 'pagos.usuario_id')
            ->orderBy('pagos.created_at')
            ->orderBy('pagos.id')
            ->get([
                'pagos.created_at', 'pagos.tarjeta_codigo', 'tarjetas.nombre_cliente', 'users.name as cajero',
                'pagos.metodo_pago', 'pagos.referencia', 'pagos.monto',
            ]);
    }

    /** Pagos de las tarjetas de este evento. */
    private function pagos(): Builder
    {
        return DB::table('pagos')
            ->join('tarjetas', 'tarjetas.codigo', '=', 'pagos.tarjeta_codigo')
            ->where('tarjetas.evento_id', $this->evento->id);
    }
}
