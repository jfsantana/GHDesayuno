<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Consumo;
use App\Models\Hotel;
use App\Models\Periodo;
use Illuminate\View\View;

/**
 * Semanas de lunes a domingo, solo consulta (V0.1 R32): no se abren ni se cierran. El pago se cierra
 * por restaurante y día (Fase 4.6).
 */
class PeriodoController extends Controller
{
    public function index(): View
    {
        $hotel = Hotel::actual() ?? abort(404);
        Periodo::actual($hotel);

        $aprobados = fn ($q) => $q->where('estado_aprobacion', Consumo::APROBADO);

        return view('admin.periodos.index', [
            'periodos' => Periodo::semanas()->where('hotel_id', $hotel->id)
                ->withCount(['consumos as desayunos' => $aprobados])
                ->withSum(['consumos as costo_usd' => $aprobados], 'costo_usd')
                ->orderByDesc('inicio')->paginate(15),
        ]);
    }
}
