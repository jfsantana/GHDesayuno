<?php

namespace App\Http\Controllers\Restaurante;

use App\Http\Controllers\Controller;
use App\Models\Consumo;
use App\Models\CorreccionConsumo;
use App\Support\Entregas\Correcciones;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Corrección de entregas del administrativo del restaurante (Fase 4.8). Solo el código del ticket:
 * nunca el titular ni la reserva (regla 7e).
 */
class CorreccionController extends Controller
{
    public function index(Request $request, Correcciones $correcciones): View
    {
        $restauranteId = $request->user()->restaurante_id;
        $entregas = Correcciones::corregibles($restauranteId)->with(['linea.tarjeta', 'producto'])->paginate(20, ['*'], 'entregas');

        return view('restaurante.correcciones.index', [
            'entregas' => $entregas,
            'opciones' => $entregas->getCollection()->mapWithKeys(fn (Consumo $c) => [$c->id => $correcciones->opciones($c)]),
            'hechas' => CorreccionConsumo::with(['consumo.linea.tarjeta', 'productoAntes', 'productoDespues', 'usuario'])
                ->where('restaurante_id', $restauranteId)->latest('id')->paginate(10, ['*'], 'hechas'),
        ]);
    }

    public function store(Request $request, Consumo $consumo, Correcciones $correcciones): RedirectResponse
    {
        $datos = $request->validate([
            'destino' => ['required', 'string', 'max:20'],
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'destino.required' => 'Elige si se anula o a qué comida se cambia.',
            'motivo.required' => 'Escribe el motivo de la corrección.',
            'motivo.min' => 'El motivo debe explicar la razón (al menos 10 caracteres).',
        ]);

        try {
            $correccion = $correcciones->corregir($consumo, $datos['destino'], $datos['motivo'], $request->user());
        } catch (NoSePuedeEmitir $e) {
            return back()->withInput()->withErrors(['correccion' => $e->getMessage()]);
        }

        return redirect()->route('restaurante.correcciones.index')->with('exito', $correccion->accion === CorreccionConsumo::ANULAR
            ? 'Entrega anulada: ya no se cobra y la comida vuelve a quedar disponible.'
            : 'Entrega cambiada a '.$correccion->productoDespues->nombre.'.');
    }
}
