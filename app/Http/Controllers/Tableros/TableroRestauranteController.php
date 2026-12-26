<?php

namespace App\Http\Controllers\Tableros;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Restaurante;
use App\Models\User;
use App\Support\Tableros\Proyeccion;
use App\Support\Tableros\Tablero;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Tablero del administrativo del restaurante (SPEC §5.2): solo su restaurante, sin precio ni nombres. */
class TableroRestauranteController extends Controller
{
    public function index(Request $request): View
    {
        $hotel = Hotel::actual() ?? abort(404);
        $tablero = $this->tablero($request, $hotel);

        [$proyeccion, $erroresRango] = Proyeccion::desdeConsulta($request->query('desde'), $request->query('hasta'));

        return view('tableros.restaurante', $this->datos($tablero) + [
            'periodos' => Tablero::periodos($hotel),
            'dias' => $tablero->porDia()->paginate(Tablero::POR_PAGINA, ['*'], 'dias')->withQueryString(),
            'proyeccion' => $proyeccion,
            'proyectadas' => $proyeccion->paginada(),
            'totalProyectado' => $proyeccion->totalRegimen(),
            'erroresRango' => $erroresRango,
        ]);
    }

    public function pdf(Request $request): Response
    {
        $hotel = Hotel::actual() ?? abort(404);
        $tablero = $this->tablero($request, $hotel);

        return Pdf::loadView('pdf.tablero-restaurante', $this->datos($tablero) + ['hotel' => $hotel, 'dias' => $tablero->porDia()->get()])
            ->setPaper('letter')->download("tablero-{$tablero->periodo->codigo}.pdf");
    }

    private function tablero(Request $request, Hotel $hotel): Tablero
    {
        return new Tablero(Tablero::periodoElegido($hotel, $request->query('periodo')), $this->restaurante($request, $hotel));
    }

    /** El suyo; soporte (admin_all, sin restaurante) elige cuál ver, por defecto el primero activo. */
    private function restaurante(Request $request, Hotel $hotel): Restaurante
    {
        if ($propio = $request->user()->restaurante) {
            return $propio;
        }

        // Solo soporte (admin_all) puede elegir; un usuario de restaurante sin restaurante asignado no ve nada.
        abort_unless($request->user()->rol === User::ADMIN_ALL, 403);

        $elegido = Restaurante::where('hotel_id', $hotel->id)->whereKey((int) $request->query('restaurante'))->first();

        return $elegido ?? Restaurante::where('hotel_id', $hotel->id)->where('activo', true)->orderBy('nombre')->firstOr(fn () => abort(404));
    }

    private function datos(Tablero $tablero): array
    {
        return [
            'periodo' => $tablero->periodo,
            'restaurante' => $tablero->restaurante,
            'resumen' => $tablero->resumen(),
            'porTipo' => $tablero->porTipo(),
            'pendientes' => $tablero->contingenciasPendientes(),
        ];
    }
}
