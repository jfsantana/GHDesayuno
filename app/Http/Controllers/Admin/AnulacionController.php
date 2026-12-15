<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tarjeta;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Solicitudes de anulación (las aprueba o rechaza el administrador) y anulaciones hechas por el ICG. */
class AnulacionController extends Controller
{
    public function index(): View
    {
        return view('admin.anulaciones.index', [
            'pendientes' => Tarjeta::with(['reserva', 'solicitante'])->where('estado', Tarjeta::ANULACION_SOLICITADA)
                ->orderBy('anulacion_solicitada_en')->paginate(15, ['*'], 'pendientes'),
            'porIcg' => Tarjeta::with('reserva')->where('estado', Tarjeta::ANULADA)->where('motivo_anulacion', Anulacion::MOTIVO_ICG)
                ->latest('anulada_en')->paginate(10, ['*'], 'icg'),
        ]);
    }

    public function aprobar(Request $request, Tarjeta $tarjeta, Anulacion $anulacion): RedirectResponse
    {
        return $this->decidir(fn () => $anulacion->aprobar($tarjeta, $request->user()), "Tarjeta {$tarjeta->codigo} anulada.");
    }

    public function rechazar(Request $request, Tarjeta $tarjeta, Anulacion $anulacion): RedirectResponse
    {
        return $this->decidir(fn () => $anulacion->rechazar($tarjeta, $request->user()), "Se rechazó la anulación: la tarjeta {$tarjeta->codigo} sigue activa.");
    }

    private function decidir(callable $accion, string $exito): RedirectResponse
    {
        try {
            $accion();
        } catch (NoSePuedeEmitir $e) {
            return back()->withErrors(['anulacion' => $e->getMessage()]);
        }

        return back()->with('exito', $exito);
    }
}
