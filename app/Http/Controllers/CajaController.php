<?php

namespace App\Http\Controllers;

use App\Exceptions\OperacionRechazada;
use App\Http\Requests\ProcesarVentaRequest;
use App\Models\Evento;
use App\Models\Pago;
use App\Models\Tarjeta;
use App\Models\VentaItem;
use App\Support\CatalogoCaja;
use App\Support\VentaCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Punto de venta. Todo opera sobre el evento activo de la empresa del cajero.
 */
class CajaController extends Controller
{
    private const RESULTADOS_BUSQUEDA = 20;

    public function index(Request $request): View
    {
        $empresa = $request->user()->empresa;

        return view('caja.index', [
            'evento' => $empresa->eventoActivo,
            'catalogo' => CatalogoCaja::para($empresa),
            'metodos' => Pago::METODOS,
        ]);
    }

    /** Productos, precios y tasa vigentes (JSON). */
    public function catalogo(Request $request): JsonResponse
    {
        return response()->json(CatalogoCaja::para($request->user()->empresa));
    }

    /** Activa o recarga una tarjeta y registra el pago (JSON). */
    public function procesar(ProcesarVentaRequest $request, VentaCaja $venta): JsonResponse
    {
        return response()->json($venta->procesar($request->user(), $request->datos()));
    }

    /** Tarjetas perdidas: busca por nombre del comprador en el evento activo (JSON). */
    public function buscar(Request $request): JsonResponse
    {
        $nombre = $request->validate(
            ['nombre' => ['required', 'string', 'min:2', 'max:100']],
            ['nombre.required' => 'Escribe el nombre del cliente.', 'nombre.min' => 'Escribe al menos 2 letras del nombre.'],
        )['nombre'];

        $evento = $request->user()->empresa->eventoActivo;

        if (! $evento) {
            throw new OperacionRechazada('sin_evento', 'No hay un evento activo.');
        }

        if ($evento->estaVencido()) {
            throw new OperacionRechazada('vencido', Evento::MENSAJE_VENCIDO);
        }

        $consulta = $evento->tarjetas()->whereIn('estado', ['activa', 'completada']);

        // Cada palabra puede estar en cualquier parte. Mayúsculas y acentos los ignora la base de datos.
        foreach (array_slice(preg_split('/\s+/u', $nombre, -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $palabra) {
            $consulta->whereRaw("nombre_cliente like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $palabra).'%']);
        }

        $tarjetas = $consulta->with('ventaItems.producto.puesto')
            ->orderByRaw("estado = 'completada'")
            ->orderBy('nombre_cliente')
            ->limit(self::RESULTADOS_BUSQUEDA + 1)
            ->get();

        return response()->json([
            'hay_mas' => $tarjetas->count() > self::RESULTADOS_BUSQUEDA,
            'tarjetas' => $tarjetas->take(self::RESULTADOS_BUSQUEDA)->map(fn (Tarjeta $tarjeta) => [
                'codigo' => $tarjeta->codigo,
                'nombre_cliente' => $tarjeta->nombre_cliente,
                'estado' => $tarjeta->etiquetaEstado(),
                'url' => url('/t/'.$tarjeta->codigo),
                'pendientes' => $tarjeta->ventaItems
                    ->filter(fn (VentaItem $item) => $item->cantidadPendiente() > 0)
                    ->map(fn (VentaItem $item) => [
                        'cantidad' => $item->cantidadPendiente(),
                        'producto' => $item->producto->nombre,
                        'puesto' => $item->producto->puesto->nombre,
                    ])
                    ->values(),
            ])->values(),
        ]);
    }
}
