<?php

namespace App\Http\Controllers\Gerente;

use App\Http\Controllers\Controller;
use App\Models\Ajuste;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Restaurante;
use App\Support\Entregas\SinTasa;
use App\Support\Entregas\TasaDelDia;
use App\Support\Reportes\Ajustes;
use App\Support\Reportes\Reporte;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Ajustes de cuadre (SPEC §7b): solo el gerente del hotel. Caen en el periodo en curso; no tocan tarjetas ni comidas. */
class AjusteController extends Controller
{
    public function index(): View
    {
        $hotel = Hotel::actual() ?? abort(404);

        return view('gerente.ajustes', [
            'cerrados' => Periodo::where('hotel_id', $hotel->id)->where('estado', Periodo::CERRADO)->orderByDesc('anio')->orderByDesc('mes')->get(),
            'restaurantes' => Restaurante::where('hotel_id', $hotel->id)->orderBy('nombre')->get(),
            'ajustes' => Ajuste::with(['periodo', 'periodoAjustado', 'restaurante', 'tasa'])->latest('id')->paginate(15),
            'actual' => Periodo::actual($hotel),
        ]);
    }

    public function store(Request $request, TasaDelDia $tasas, Ajustes $ajustes): RedirectResponse
    {
        $hotel = Hotel::actual() ?? abort(404);
        $datos = $request->validate([
            'periodo_ajustado_id' => ['required', Rule::exists('periodos', 'id')->where('hotel_id', $hotel->id)->where('estado', Periodo::CERRADO)],
            'restaurante_id' => ['required', Rule::exists('restaurantes', 'id')->where('hotel_id', $hotel->id)],
            'monto_usd' => ['required', 'decimal:0,2', 'between:-100000,100000', 'not_in:0,0.0,0.00'],
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'periodo_ajustado_id.required' => 'Elige el periodo cerrado que se corrige.',
            'periodo_ajustado_id.exists' => 'Solo se ajustan periodos cerrados.',
            'restaurante_id.required' => 'Elige el restaurante.',
            'monto_usd.required' => 'Escribe el monto en USD.',
            'monto_usd.decimal' => 'El monto lleva a lo sumo 2 decimales.',
            'monto_usd.not_in' => 'El monto no puede ser cero.',
            'motivo.min' => 'Explica el motivo en al menos 10 caracteres.',
        ]);

        try {
            $tasa = $tasas->para(CarbonImmutable::today());
        } catch (SinTasa) {
            return back()->withInput()->withErrors(['monto_usd' => 'No hay tasa del dólar en el ICG: no se puede calcular el equivalente en Bs.']);
        }

        $usd = number_format((float) $datos['monto_usd'], 2, '.', '');
        $ajuste = $ajustes->registrar($hotel, (int) $datos['periodo_ajustado_id'], (int) $datos['restaurante_id'], $usd, $datos['motivo'], $tasa, $request->user());

        return redirect()->route('gerente.ajustes.index')
            ->with('exito', "Ajuste registrado: USD {$usd} = Bs ".Reporte::dinero($ajuste->monto_bs)." en el periodo {$ajuste->periodo->codigo}.");
    }
}
