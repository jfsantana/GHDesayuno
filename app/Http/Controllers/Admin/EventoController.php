<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\EventoRequest;
use App\Models\Evento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EventoController extends AdminController
{
    public function index(): View
    {
        return view('admin.eventos.index', [
            'eventos' => $this->empresa()->eventos()
                ->withCount(['puestos', 'productos', 'tarjetas'])
                ->orderByDesc('activo')
                ->orderByDesc('fecha_evento')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.eventos.formulario', ['evento' => new Evento]);
    }

    public function store(EventoRequest $request): RedirectResponse
    {
        $evento = $this->empresa()->eventos()->create($request->validated());

        return redirect()->route('admin.eventos.index')
            ->with('exito', "Se creó \"{$evento->nombre}\". Actívalo cuando vayas a usarlo.");
    }

    public function edit(int $evento): View
    {
        return view('admin.eventos.formulario', ['evento' => $this->buscar($evento)]);
    }

    public function update(EventoRequest $request, int $evento): RedirectResponse
    {
        $this->buscar($evento)->update($request->validated());

        return redirect()->route('admin.eventos.index')->with('exito', 'Cambios guardados.');
    }

    public function destroy(int $evento): RedirectResponse
    {
        $evento = $this->buscar($evento);

        if ($evento->activo) {
            return back()->with('aviso', 'No se puede eliminar el evento activo.');
        }

        // Se conserva el historial: solo se eliminan eventos vacíos.
        if ($evento->puestos()->exists() || $evento->productos()->exists() || $evento->tarjetas()->exists()) {
            return back()->with('aviso', "\"{$evento->nombre}\" tiene puestos, productos o tarjetas y no se puede eliminar.");
        }

        $evento->delete();

        return redirect()->route('admin.eventos.index')->with('exito', 'Evento eliminado.');
    }

    /** Deja este evento como el único activo de la empresa. */
    public function activar(int $evento): RedirectResponse
    {
        $evento = $this->buscar($evento);

        DB::transaction(function () use ($evento) {
            // Bloquea los eventos de la empresa para que dos activaciones simultáneas no dejen dos activos.
            $this->empresa()->eventos()->lockForUpdate()->get();
            $this->empresa()->eventos()->whereKeyNot($evento->id)->update(['activo' => false]);
            $evento->update(['activo' => true]);
        });

        return redirect()->route('admin.eventos.index')->with('exito', "\"{$evento->nombre}\" es ahora el evento activo.");
    }

    public function desactivar(int $evento): RedirectResponse
    {
        $evento = $this->buscar($evento);
        $evento->update(['activo' => false]);

        return redirect()->route('admin.eventos.index')->with('exito', "\"{$evento->nombre}\" quedó desactivado.");
    }

    private function buscar(int $id): Evento
    {
        return $this->empresa()->eventos()->findOrFail($id);
    }
}
