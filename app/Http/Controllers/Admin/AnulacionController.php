<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tarjeta;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Solicitudes de anulación y anulaciones hechas por el ICG.
 * - El administrador decide las de los tickets por habitación.
 * - El gerente decide las de los tickets manuales (Fase 4.4, decisión 3).
 */
class AnulacionController extends Controller
{
    public function index(Request $request): View
    {
        $gerente = $this->esGerente($request);

        return view('admin.anulaciones.index', [
            'ruta' => $gerente ? 'gerente' : 'admin',
            'gerente' => $gerente,
            'pendientes' => $this->suyas($request, Tarjeta::with(['reserva', 'beneficiario', 'solicitante']))->where('estado', Tarjeta::ANULACION_SOLICITADA)
                ->orderBy('anulacion_solicitada_en')->paginate(15, ['*'], 'pendientes'),
            'porIcg' => $gerente ? null : Tarjeta::with('reserva')->where('estado', Tarjeta::ANULADA)->where('motivo_anulacion', Anulacion::MOTIVO_ICG)
                ->latest('anulada_en')->paginate(10, ['*'], 'icg'),
        ]);
    }

    public function aprobar(Request $request, Tarjeta $tarjeta, Anulacion $anulacion): RedirectResponse
    {
        $this->exigirSuya($request, $tarjeta);

        return $this->decidir(fn () => $anulacion->aprobar($tarjeta, $request->user()), "Ticket {$tarjeta->codigo} anulado.");
    }

    public function rechazar(Request $request, Tarjeta $tarjeta, Anulacion $anulacion): RedirectResponse
    {
        $this->exigirSuya($request, $tarjeta);

        return $this->decidir(fn () => $anulacion->rechazar($tarjeta, $request->user()), "Se rechazó la anulación: el ticket {$tarjeta->codigo} sigue activo.");
    }

    private function esGerente(Request $request): bool
    {
        return $request->routeIs('gerente.*');
    }

    /** El gerente ve solo los manuales; el administrador, los demás. */
    private function suyas(Request $request, Builder $q): Builder
    {
        return $this->esGerente($request)
            ? $q->whereIn('tipo', Tarjeta::TIPOS_MANUALES)
            : $q->whereNotIn('tipo', Tarjeta::TIPOS_MANUALES);
    }

    private function exigirSuya(Request $request, Tarjeta $tarjeta): void
    {
        abort_unless($tarjeta->esManual() === $this->esGerente($request), 403);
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
