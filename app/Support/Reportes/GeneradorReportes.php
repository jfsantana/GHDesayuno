<?php

namespace App\Support\Reportes;

use App\Models\Ajuste;
use App\Models\Consumo;
use App\Models\CorteReporte;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Restaurante;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/** Genera los 5 reportes de un periodo cerrado y guarda cada PDF con su huella (DECISIONES §2.23). */
class GeneradorReportes
{
    /** @return Collection<int, CorteReporte> */
    public function generar(Periodo $periodo): Collection
    {
        if ($periodo->cortes()->exists()) {
            return $periodo->cortes()->get();
        }

        $cortes = collect();

        foreach ($this->restaurantes($periodo) as $restaurante) {
            foreach (CorteReporte::TIPOS_RESTAURANTE as $tipo) {
                $cortes->push($this->guardar(new Reporte($periodo, $tipo, $restaurante)));
            }
        }

        foreach (CorteReporte::TIPOS_HOTEL as $tipo) {
            $cortes->push($this->guardar(new Reporte($periodo, $tipo)));
        }

        return $cortes;
    }

    /** Restaurantes activos y los que tuvieron movimientos en el periodo. */
    public function restaurantes(Periodo $periodo): Collection
    {
        $conMovimientos = Consumo::where('periodo_id', $periodo->id)->where('estado_aprobacion', Consumo::APROBADO)->distinct()->pluck('restaurante_id')
            ->merge(Ajuste::where('periodo_id', $periodo->id)->distinct()->pluck('restaurante_id'));

        return Restaurante::where('hotel_id', $periodo->hotel_id)
            ->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $conMovimientos))
            ->orderBy('nombre')->get();
    }

    /** PDF completo, sin paginar, con el total general al final (CLAUDE.md, reportes de costos). */
    public static function pdf(Reporte $reporte): string
    {
        return Pdf::loadView('pdf.reporte', [
            'reporte' => $reporte,
            'hotel' => Hotel::find($reporte->periodo->hotel_id),
            'filas' => $reporte->consulta()->get(),
            'total' => $reporte->totalGeneral(),
            'secciones' => $reporte->secciones(),
        ])->setPaper('letter', $reporte->tipo === CorteReporte::HOTEL_CONCILIACION ? 'landscape' : 'portrait')->output();
    }

    private function guardar(Reporte $reporte): CorteReporte
    {
        $contenido = self::pdf($reporte);
        $nombre = strtolower(str_replace('_', '-', $reporte->tipo)).($reporte->restaurante ? '-'.$reporte->restaurante->id : '');
        $archivo = "reportes/{$reporte->periodo->codigo}/{$nombre}.pdf";
        Storage::disk('local')->put($archivo, $contenido);
        $totales = $reporte->totales();

        return CorteReporte::create([
            'periodo_id' => $reporte->periodo->id, 'restaurante_id' => $reporte->restaurante?->id, 'tipo' => $reporte->tipo,
            'desayunos' => $totales['desayunos'], 'total_usd' => $totales['usd'], 'total_bs' => $totales['bs'],
            'archivo' => $archivo, 'huella' => hash('sha256', $contenido), 'generado_por' => null, 'generado_en' => now(),
        ]);
    }
}
