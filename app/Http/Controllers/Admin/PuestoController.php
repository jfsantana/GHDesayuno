<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\PuestoRequest;
use App\Models\Puesto;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Puestos del evento activo. */
class PuestoController extends AdminController
{
    public function index(): View
    {
        $evento = $this->empresa()->eventoActivo;

        return view('admin.puestos.index', [
            'evento' => $evento,
            'puestos' => $evento?->puestos()->withCount(['productos', 'usuarios'])->orderBy('nombre')->get() ?? collect(),
        ]);
    }

    public function create(): View
    {
        return view('admin.puestos.formulario', [
            'evento' => $this->eventoActivo(),
            'puesto' => new Puesto(['activo' => true]),
        ]);
    }

    public function store(PuestoRequest $request): RedirectResponse
    {
        $puesto = $this->eventoActivo()->puestos()->create($request->datos());

        return redirect()->route('admin.puestos.index')->with('exito', "Se creó \"{$puesto->nombre}\".");
    }

    public function edit(int $puesto): View
    {
        return view('admin.puestos.formulario', [
            'evento' => $this->eventoActivo(),
            'puesto' => $this->buscar($puesto),
        ]);
    }

    public function update(PuestoRequest $request, int $puesto): RedirectResponse
    {
        $this->buscar($puesto)->update($request->datos());

        return redirect()->route('admin.puestos.index')->with('exito', 'Cambios guardados.');
    }

    public function destroy(int $puesto): RedirectResponse
    {
        $puesto = $this->buscar($puesto);

        if ($puesto->productos()->exists()) {
            return back()->with('aviso', "\"{$puesto->nombre}\" tiene productos. Muévelos o elimínalos primero.");
        }

        if ($puesto->usuarios()->exists()) {
            return back()->with('aviso', "\"{$puesto->nombre}\" tiene personas asignadas. Reasígnalas primero en Equipo.");
        }

        $puesto->delete();

        return redirect()->route('admin.puestos.index')->with('exito', 'Puesto eliminado.');
    }

    private function buscar(int $id): Puesto
    {
        return $this->eventoActivo()->puestos()->findOrFail($id);
    }
}
