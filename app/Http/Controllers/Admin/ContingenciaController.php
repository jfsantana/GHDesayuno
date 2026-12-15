<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contingencia;
use App\Support\Entregas\Contingencias;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Aprobación de las entregas de contingencia (SPEC §9b paso 4). */
class ContingenciaController extends Controller
{
    public function index(): View
    {
        return view('admin.contingencia.index', [
            'pendientes' => Contingencia::with(['tarjeta.reserva', 'restaurante', 'cargador'])->where('estado', Contingencia::PENDIENTE)
                ->orderBy('entregado_en')->paginate(15, ['*'], 'pendientes'),
            'decididas' => Contingencia::with(['tarjeta', 'restaurante', 'decisor'])->where('estado', '!=', Contingencia::PENDIENTE)
                ->latest('decidido_en')->paginate(10, ['*'], 'decididas'),
        ]);
    }

    public function aprobar(Request $request, Contingencia $contingencia, Contingencias $contingencias): RedirectResponse
    {
        return $this->decidir(fn () => $contingencias->aprobar($contingencia, $request->user()), 'Entrega de contingencia aprobada.');
    }

    public function rechazar(Request $request, Contingencia $contingencia, Contingencias $contingencias): RedirectResponse
    {
        return $this->decidir(fn () => $contingencias->rechazar($contingencia, $request->user()), 'Entrega de contingencia rechazada: esos desayunos vuelven a quedar disponibles.');
    }

    private function decidir(callable $accion, string $exito): RedirectResponse
    {
        try {
            $accion();
        } catch (NoSePuedeEmitir $e) {
            return back()->withErrors(['contingencia' => $e->getMessage()]);
        }

        return back()->with('exito', $exito);
    }
}
