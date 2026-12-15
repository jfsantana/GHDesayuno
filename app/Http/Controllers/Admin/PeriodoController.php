<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Consumo;
use App\Models\Hotel;
use App\Models\Periodo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Los 12 periodos de un año (una página por año). Se abren y cierran solos:
 * no hay botón de cierre (el cierre automático llega en la fase 3.2).
 */
class PeriodoController extends Controller
{
    public function index(Request $request): View
    {
        $hotel = Hotel::actual() ?? abort(404);
        $hoy = now()->timezone(config('app.timezone'));
        Periodo::actual($hotel);

        $primero = (int) (Periodo::where('hotel_id', $hotel->id)->min('anio') ?? $hoy->year);
        $anio = (int) ($request->validate(['anio' => ['nullable', 'integer', 'between:'.$primero.','.$hoy->year]])['anio'] ?? $hoy->year);

        $periodos = Periodo::where('hotel_id', $hotel->id)->where('anio', $anio)
            ->withCount(['consumos as entregas' => fn ($q) => $q->where('estado_aprobacion', Consumo::APROBADO)])
            ->get()
            ->keyBy('mes');

        $meses = collect(range(1, 12))->map(fn (int $mes) => [
            'fecha' => Carbon::create($anio, $mes, 1, 0, 0, 0, config('app.timezone')),
            'periodo' => $periodos->get($mes),
            'futuro' => $anio > $hoy->year || ($anio === $hoy->year && $mes > $hoy->month),
        ]);

        return view('admin.periodos.index', [
            'anio' => $anio,
            'anterior' => $anio > $primero ? $anio - 1 : null,
            'siguiente' => $anio < $hoy->year ? $anio + 1 : null,
            'meses' => $meses,
        ]);
    }
}
