<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReservaRef;
use App\Support\Auditoria\Auditor;
use App\Support\Derechos\Sincronizador;
use App\Support\Icg\IcgIncompleto;
use App\Support\Icg\IcgNoDisponible;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Desayunos por habitación (V0.1 Fase 4.2): consulta para controlar lo calculado desde el ICG.
 * Sin nombres ni datos de contacto.
 */
class DesayunoHabitacionController extends Controller
{
    public function index(Request $request): View
    {
        $datos = $request->validate([
            'por' => ['nullable', 'in:reserva,habitacion'],
            'numero' => ['nullable', 'regex:/^\d{1,9}$/'],
        ], ['numero.regex' => 'Escribe solo el número, sin letras ni espacios.']);

        $por = $datos['por'] ?? 'reserva';
        $numero = $datos['numero'] ?? null;
        $reservas = null;

        if ($numero !== null) {
            $reservas = ReservaRef::query()
                ->when($por === 'reserva', fn ($q) => $q->where('num_reserva', $numero))
                ->when($por === 'habitacion', fn ($q) => $q->whereHas('habitacionesIcg', fn ($h) => $h->where('habitacion', (int) $numero)->whereDate('salida', '>=', today()))
                    ->orderBy('check_in'))
                ->with('habitacionesIcg.derechos')
                ->paginate(5)->withQueryString();
        }

        return view('admin.desayunos.index', compact('por', 'numero', 'reservas'));
    }

    public function releer(Request $request, Sincronizador $sincronizador): RedirectResponse
    {
        $numero = $request->validate(['numero' => ['required', 'regex:/^\d{1,9}$/']], ['numero.regex' => 'Escribe solo el número de la reserva.'])['numero'];
        $volver = redirect()->route('admin.desayunos.index', ['por' => 'reserva', 'numero' => $numero]);

        try {
            $ref = $sincronizador->releer($numero);
        } catch (IcgIncompleto $e) {
            return $volver->with('aviso', $e->getMessage().' La reserva queda pendiente.');
        } catch (IcgNoDisponible) {
            return $volver->with('aviso', 'El ICG no respondió. La reserva queda pendiente y se vuelve a intentar sola en unos minutos.');
        } catch (LockTimeoutException) {
            return $volver->with('aviso', 'La reserva se está releyendo en este momento. Prueba de nuevo en unos segundos.');
        }

        if (! $ref) {
            return $volver->with('aviso', "La reserva {$numero} no existe en el ICG.");
        }

        $ref->load('habitacionesIcg.derechos');
        Auditor::registrar('DERECHOS_RELEIDOS', $ref, despues: [
            'num_reserva' => $ref->num_reserva,
            'habitaciones' => $ref->habitacionesIcg->count(),
            'derechos' => $ref->habitacionesIcg->sum(fn ($h) => $h->derechos->count()),
        ]);

        return $volver->with('exito', "Reserva {$numero} releída del ICG.");
    }
}
