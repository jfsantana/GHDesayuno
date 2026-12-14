<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CierreCsv;
use App\Support\CierreEvento;
use App\Support\EmpresaDeTrabajo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cierre del evento activo. Se puede consultar y exportar aunque el evento haya vencido:
 * es justo cuando más se necesita.
 */
class ReporteController extends Controller
{
    public function index(Request $request): View
    {
        $empresa = EmpresaDeTrabajo::para($request);
        $evento = $empresa?->eventoActivo;

        return view('admin.dashboard', [
            'empresa' => $empresa,
            'cierre' => $evento ? new CierreEvento($evento) : null,
        ]);
    }

    public function exportar(Request $request): StreamedResponse|RedirectResponse
    {
        $empresa = $request->attributes->get('empresa');
        $evento = $empresa->eventoActivo;

        if (! $evento) {
            return redirect()->route('admin.dashboard')->with('aviso', 'No hay un evento activo para exportar.');
        }

        $csv = new CierreCsv(new CierreEvento($evento), $empresa);
        $archivo = 'cierre-'.Str::slug($evento->nombre).'-'.now()->format('Y-m-d-Hi').'.csv';

        return response()->streamDownload(
            function () use ($csv) {
                $salida = fopen('php://output', 'w');
                $csv->escribir($salida);
                fclose($salida);
            },
            $archivo,
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
