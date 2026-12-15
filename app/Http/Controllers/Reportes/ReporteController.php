<?php

namespace App\Http\Controllers\Reportes;

use App\Http\Controllers\Controller;
use App\Mail\ReportesDeCierre;
use App\Models\CorteReporte;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Restaurante;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Reportes\Reporte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reportes de los periodos cerrados (SPEC §7, DECISIONES §2.23). El administrador y el gerente ven todos;
 * el administrativo de un restaurante, solo los dos suyos. Las mismas rutas viven bajo admin., gerente. y restaurante.
 */
class ReporteController extends Controller
{
    public function index(Request $request): View
    {
        $hotel = Hotel::actual() ?? abort(404);

        return view('reportes.index', [
            'prefijo' => $this->prefijo($request),
            'periodos' => Periodo::where('hotel_id', $hotel->id)->where('estado', Periodo::CERRADO)
                ->orderByDesc('anio')->orderByDesc('mes')->paginate(12),
        ]);
    }

    public function show(Request $request, Periodo $periodo): View
    {
        abort_unless($periodo->estaCerrado(), 404);
        $usuario = $request->user();
        $cortes = $periodo->cortes()->with('restaurante')->get();

        if ($usuario->esDeRestaurante()) {
            $cortes = $cortes->where('restaurante_id', $usuario->restaurante_id);
        }

        return view('reportes.show', [
            'prefijo' => $this->prefijo($request),
            'periodo' => $periodo,
            'hotel' => $cortes->whereNull('restaurante_id')->sortBy(fn ($c) => array_search($c->tipo, CorteReporte::TIPOS_HOTEL, true)),
            'restaurantes' => $cortes->whereNotNull('restaurante_id')->groupBy('restaurante_id'),
        ]);
    }

    /** El reporte en pantalla: paginado, con el total de la página y el total general del periodo. */
    public function ver(Request $request, Periodo $periodo, string $tipo, ?Restaurante $restaurante = null): View
    {
        $reporte = $this->reporte($request, $periodo, $tipo, $restaurante);
        $filas = $reporte->consulta()->paginate(Reporte::POR_PAGINA)->withQueryString();

        return view('reportes.ver', [
            'prefijo' => $this->prefijo($request),
            'reporte' => $reporte,
            'filas' => $filas,
            'totales' => [
                $reporte->filaTotal('Total de la página', $reporte->sumaDe($filas->items())),
                $reporte->filaTotal('Total general del periodo', $reporte->totalGeneral()),
            ],
            'secciones' => $reporte->secciones(),
        ]);
    }

    /** El PDF guardado al cierre, solo si su huella sigue igual (P3.2-05). */
    public function descargar(Request $request, Periodo $periodo, string $tipo, ?Restaurante $restaurante = null): StreamedResponse|RedirectResponse
    {
        $this->reporte($request, $periodo, $tipo, $restaurante);
        $corte = $periodo->cortes()->with(['periodo', 'restaurante'])->where('tipo', $tipo)->where('restaurante_id', $restaurante?->id)->first();

        abort_unless($corte, 404, 'Este reporte no se generó en el cierre del periodo.');

        if (! $corte->integro()) {
            Log::error("Reporte {$corte->id} ({$tipo} {$periodo->codigo}): la huella no coincide con el archivo guardado.");
            Auditor::registrar('REPORTE_ALTERADO', $corte, despues: ['periodo' => $periodo->codigo, 'tipo' => $tipo]);

            return back()->withErrors(['reporte' => 'El archivo de este reporte fue alterado después del cierre: no se entrega. Avisa al administrador del sistema.']);
        }

        Auditor::registrar('REPORTE_DESCARGADO', $corte, despues: ['periodo' => $periodo->codigo, 'tipo' => $tipo]);

        return Storage::disk('local')->download($corte->archivo, ReportesDeCierre::nombreArchivo($corte), ['Content-Type' => 'application/pdf']);
    }

    /** Valida el tipo y el permiso: el restaurante solo los dos suyos (P3.2-06). */
    private function reporte(Request $request, Periodo $periodo, string $tipo, ?Restaurante $restaurante): Reporte
    {
        abort_unless($periodo->estaCerrado(), 404);
        $deRestaurante = in_array($tipo, CorteReporte::TIPOS_RESTAURANTE, true);
        abort_unless($deRestaurante || in_array($tipo, CorteReporte::TIPOS_HOTEL, true), 404);
        abort_unless($deRestaurante === ($restaurante !== null), 404);
        abort_if($restaurante && $restaurante->hotel_id !== $periodo->hotel_id, 404);

        /** @var User $usuario */
        $usuario = $request->user();

        if ($usuario->esDeRestaurante()) {
            abort_unless($deRestaurante && $restaurante->id === $usuario->restaurante_id, 403, 'Solo puedes ver los reportes de tu restaurante.');
        }

        return new Reporte($periodo, $tipo, $restaurante);
    }

    private function prefijo(Request $request): string
    {
        return explode('.', $request->route()->getName())[0];
    }
}
