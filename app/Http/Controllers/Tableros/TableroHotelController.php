<?php

namespace App\Http\Controllers\Tableros;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\TasaCambio;
use App\Support\Tableros\Tablero;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Tablero del hotel (Indicadores): administrador y gerente (SPEC §6, DECISIONES §2.24). */
class TableroHotelController extends Controller
{
    public function index(Request $request): View
    {
        $hotel = Hotel::actual() ?? abort(404);
        $tablero = new Tablero(Tablero::periodoElegido($hotel, $request->query('periodo')));
        $numero = $request->validate(['reserva' => ['nullable', 'string', 'max:30']])['reserva'] ?? null;

        return view('tableros.hotel', $this->datos($hotel, $tablero) + [
            'prefijo' => explode('.', $request->route()->getName())[0],
            'periodos' => Tablero::periodos($hotel),
            'numero' => $numero,
            'reserva' => filled($numero) ? Tablero::reserva($numero) : null,
            'rechazos' => $tablero->rechazos()->paginate(10, ['*'], 'rechazos')->withQueryString(),
            'tasas' => TasaCambio::orderByDesc('fecha')->paginate(10, ['*'], 'tasas')->withQueryString(),
        ]);
    }

    public function pdf(Request $request): Response
    {
        $hotel = Hotel::actual() ?? abort(404);
        $tablero = new Tablero(Tablero::periodoElegido($hotel, $request->query('periodo')));

        return Pdf::loadView('pdf.tablero-hotel', $this->datos($hotel, $tablero) + [
            'rechazosPorMotivo' => $tablero->rechazos()->reorder()->selectRaw('motivo, COUNT(*) AS total')->groupBy('motivo')->orderBy('motivo')->pluck('total', 'motivo'),
        ])->setPaper('letter')->download("indicadores-{$tablero->periodo->codigo}.pdf");
    }

    private function datos(Hotel $hotel, Tablero $tablero): array
    {
        return [
            'hotel' => $hotel,
            'periodo' => $tablero->periodo,
            'resumen' => $tablero->resumen(),
            'anio' => $tablero->porAnio(),
            'aPagar' => $tablero->aPagar(),
            'totalAPagar' => $tablero->totalAPagar(),
            'pendientes' => $tablero->contingenciasPendientes(),
            'noConsumidos' => $tablero->noConsumidos(),
            'alertas' => $tablero->alertas(),
        ];
    }
}
