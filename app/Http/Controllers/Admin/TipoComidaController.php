<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TipoComidaRequest;
use App\Models\Hotel;
use App\Models\Producto;
use App\Models\TipoComida;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Tipos de comida con su horario (Fase 4.8). Se desactivan; solo se borra un tipo que nunca se usó. Los cambios
 * quedan en la auditoría.
 */
class TipoComidaController extends Controller
{
    public function index(): View
    {
        $tipos = TipoComida::where('hotel_id', Hotel::actual()?->id)->orderBy('orden')->orderBy('id')->get();
        $comidas = Producto::vigentes()->where('activo', true)->where('hotel_id', Hotel::actual()?->id)
            ->selectRaw('tipo, COUNT(*) AS total')->groupBy('tipo')->pluck('total', 'tipo');

        return view('admin.tipos-comida.index', ['tipos' => $tipos, 'comidas' => $comidas, 'enUso' => TipoComida::codigosEnUso()]);
    }

    public function create(): View
    {
        $siguiente = (int) TipoComida::where('hotel_id', Hotel::actual()?->id)->max('orden') + 1;

        return view('admin.tipos-comida.formulario', ['tipo' => new TipoComida(['activo' => true, 'orden' => $siguiente, 'inicio' => '15:00', 'cierre' => '18:00'])]);
    }

    public function store(TipoComidaRequest $request): RedirectResponse
    {
        $tipo = Hotel::actual()->tiposComida()->create($request->datos());

        return redirect()->route('admin.tipos-comida.index')->with('exito', "Se creó el tipo de comida \"{$tipo->nombre}\".");
    }

    public function edit(TipoComida $tipo): View
    {
        return view('admin.tipos-comida.formulario', ['tipo' => $tipo]);
    }

    public function update(TipoComidaRequest $request, TipoComida $tipo): RedirectResponse
    {
        $tipo->update($request->datos());

        return redirect()->route('admin.tipos-comida.index')->with('exito', 'Cambios guardados.');
    }

    /** Solo se borra un tipo sin ningún registro (comidas, derechos ni contingencias): si no, se desactiva. */
    public function destroy(TipoComida $tipo): RedirectResponse
    {
        if ($tipo->esBase()) {
            return back()->with('aviso', 'El desayuno no se puede eliminar: es la comida que ofrece el hotel.');
        }

        if ($tipo->enUso()) {
            return back()->with('aviso', "El tipo \"{$tipo->nombre}\" ya tiene registros (comidas, desayunos o entregas): no se puede eliminar. Si no se debe usar, desactívalo.");
        }

        $tipo->delete();

        return redirect()->route('admin.tipos-comida.index')->with('exito', "Se eliminó el tipo de comida \"{$tipo->nombre}\".");
    }
}
