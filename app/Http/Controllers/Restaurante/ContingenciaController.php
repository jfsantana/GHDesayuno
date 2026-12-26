<?php

namespace App\Http\Controllers\Restaurante;

use App\Http\Controllers\Controller;
use App\Models\Contingencia;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Producto;
use App\Support\Entregas\Contingencias;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Entregas de contingencia del administrativo del restaurante (SPEC §9b): planilla en PDF y carga.
 * Solo ve lo de su restaurante, y nunca el nombre del titular ni la reserva (regla 7e).
 */
class ContingenciaController extends Controller
{
    public const FILAS = 10;

    public function index(Request $request): View
    {
        $restauranteId = $request->user()->restaurante_id;

        return view('restaurante.contingencia.index', [
            'filas' => self::FILAS,
            // Fase 4.8: solo las comidas con horario en el hotel.
            'tipos' => Hotel::actual()?->tiposConHorario() ?: [Producto::DESAYUNO],
            'resultados' => $request->session()->get('resultados_contingencia', []),
            'cargadas' => Contingencia::with('tarjeta')->where('restaurante_id', $restauranteId)->latest('id')->paginate(15, ['*'], 'cargadas'),
            'rechazos' => EscaneoRechazado::where('origen', EscaneoRechazado::CONTINGENCIA)->where('restaurante_id', $restauranteId)
                ->latest('id')->paginate(10, ['*'], 'rechazos'),
        ]);
    }

    public function planilla(Request $request): Response
    {
        $hotel = Hotel::actual();
        $datos = ['hotel' => $hotel, 'restaurante' => $request->user()->restaurante, 'filas' => 25];

        return Pdf::loadView('pdf.planilla-contingencia', $datos)->setPaper('letter')->download('planilla-contingencia.pdf');
    }

    public function store(Request $request, Contingencias $contingencias): RedirectResponse
    {
        // Las filas en blanco de la planilla no cuentan (la comida viene elegida por defecto: no cuenta como escrita).
        $lineas = collect($request->input('lineas', []))->filter(fn ($l) => is_array($l) && collect($l)->except('tipo')->filter(fn ($v) => filled($v))->isNotEmpty())->values()->all();
        $request->merge(['lineas' => $lineas]);
        $request->validate([
            'lineas' => ['required', 'array', 'min:1', 'max:'.self::FILAS],
            'lineas.*.fecha' => ['required', 'date_format:Y-m-d'],
            'lineas.*.hora' => ['required', 'date_format:H:i'],
            'lineas.*.codigo' => ['required', 'string', 'max:12'],
            'lineas.*.cantidad' => ['required', 'integer', 'min:1', 'max:50'],
            'lineas.*.tipo' => ['nullable', Rule::in(Producto::tipos(soloActivos: true))],
        ], [
            'lineas.required' => 'Escribe al menos una línea de la planilla.',
            'lineas.*.fecha.required' => 'Cada línea necesita la fecha.',
            'lineas.*.hora.required' => 'Cada línea necesita la hora.',
            'lineas.*.codigo.required' => 'Cada línea necesita el código de la tarjeta.',
            'lineas.*.cantidad.required' => 'Cada línea necesita la cantidad de comidas.',
            'lineas.*.tipo.in' => 'Elige la comida de la línea.',
        ]);

        $resultados = $contingencias->cargar($lineas, $request->user());
        $aceptadas = collect($resultados)->where('aceptada', true)->count();

        return redirect()->route('restaurante.contingencia.index')
            ->with('resultados_contingencia', $resultados)
            ->with('exito', "Planilla cargada: {$aceptadas} de ".count($resultados).' línea(s) aceptada(s).');
    }
}
