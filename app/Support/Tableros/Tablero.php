<?php

namespace App\Support\Tableros;

use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\CorteReporte;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\ReservaRef;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Support\Reportes\Reporte;
use App\Support\Tarjetas\Anulacion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Indicadores de los tableros (DECISIONES §2.24, docs/PROPUESTA-FASE-3.3.md). Solo consultan: el periodo
 * elegido no cambia dónde caen los consumos. Con restaurante, todo se limita a ese restaurante.
 */
class Tablero
{
    public function __construct(public readonly Periodo $periodo, public readonly ?Restaurante $restaurante = null) {}

    /** Periodo pedido en el selector (por código AAAA-MM); si no existe, el en curso. */
    public static function periodoElegido(Hotel $hotel, ?string $codigo): Periodo
    {
        $actual = Periodo::actual($hotel);

        if ($codigo && preg_match('/^\d{4}-\d{2}$/', $codigo)) {
            return Periodo::where('hotel_id', $hotel->id)->where('codigo', $codigo)->first() ?? $actual;
        }

        return $actual;
    }

    /** @return Collection<int, Periodo> */
    public static function periodos(Hotel $hotel): Collection
    {
        return Periodo::where('hotel_id', $hotel->id)->orderByDesc('anio')->orderByDesc('mes')->get();
    }

    private function consumos(): Builder
    {
        return DB::table('consumos as c')->where('c.periodo_id', $this->periodo->id)->where('c.estado_aprobacion', Consumo::APROBADO)
            ->when($this->restaurante, fn ($q) => $q->where('c.restaurante_id', $this->restaurante->id));
    }

    /** Desayunos, costo y (solo para el hotel) precio de referencia y diferencia, en USD y Bs. */
    public function resumen(): object
    {
        $porTasa = $this->consumos()->join('tasas_cambio as tc', 'tc.id', '=', 'c.tasa_id')
            ->selectRaw('COUNT(*) AS desayunos, SUM(c.costo_usd) AS costo_usd, SUM(c.costo_bs) AS costo_bs,
                SUM(c.precio_venta_usd) AS precio_usd, ROUND(SUM(c.precio_venta_usd) * tc.tasa, 2) AS precio_bs')
            ->groupBy('c.tasa_id', 'tc.tasa');

        $r = DB::query()->fromSub($porTasa, 'x')->selectRaw('COALESCE(SUM(desayunos), 0) AS desayunos, COALESCE(SUM(costo_usd), 0) AS costo_usd,
            COALESCE(SUM(costo_bs), 0) AS costo_bs, COALESCE(SUM(precio_usd), 0) AS precio_usd, COALESCE(SUM(precio_bs), 0) AS precio_bs')->first();
        $r->desayunos = (int) $r->desayunos;
        $r->dif_usd = Reporte::sumar((string) $r->precio_usd, '-'.$r->costo_usd);
        $r->dif_bs = Reporte::sumar((string) $r->precio_bs, '-'.$r->costo_bs);

        return $r;
    }

    /** Los 12 meses del año del periodo elegido. */
    public function porAnio(): Collection
    {
        $datos = DB::table('consumos as c')->join('periodos as p', 'p.id', '=', 'c.periodo_id')
            ->where('p.hotel_id', $this->periodo->hotel_id)->where('p.anio', $this->periodo->anio)->where('c.estado_aprobacion', Consumo::APROBADO)
            ->when($this->restaurante, fn ($q) => $q->where('c.restaurante_id', $this->restaurante->id))
            ->selectRaw('p.mes, COUNT(*) AS desayunos, SUM(c.costo_usd) AS costo_usd, SUM(c.costo_bs) AS costo_bs')
            ->groupBy('p.mes')->get()->keyBy('mes');

        return collect(range(1, 12))->map(fn (int $mes) => (object) [
            'codigo' => sprintf('%d-%02d', $this->periodo->anio, $mes),
            'desayunos' => (int) ($datos[$mes]->desayunos ?? 0),
            'costo_usd' => (string) ($datos[$mes]->costo_usd ?? '0.00'),
            'costo_bs' => (string) ($datos[$mes]->costo_bs ?? '0.00'),
        ]);
    }

    /** A pagar por restaurante en vivo: la conciliación de dinero del periodo elegido. */
    public function aPagar(): Collection
    {
        return (new Reporte($this->periodo, CorteReporte::HOTEL_DINERO))->consulta()->get();
    }

    public function totalAPagar(): object
    {
        return (new Reporte($this->periodo, CorteReporte::HOTEL_DINERO))->totalGeneral();
    }

    /** Contingencias por aprobar (todas las pendientes, del restaurante si aplica). */
    public function contingenciasPendientes(): object
    {
        $q = Contingencia::where('estado', Contingencia::PENDIENTE)->when($this->restaurante, fn ($q) => $q->where('restaurante_id', $this->restaurante->id));

        return (object) ['lineas' => (clone $q)->count(), 'desayunos' => (int) $q->sum('cantidad')];
    }

    /** Tarjetas vencidas en el mes con desayunos sin usar, a favor del hotel. */
    public function noConsumidos(): Collection
    {
        return (new Reporte($this->periodo, CorteReporte::HOTEL_CANTIDADES))->noConsumidos();
    }

    /** Tabla por día del restaurante (paginable). */
    public function porDia(): Builder
    {
        return (new Reporte($this->periodo, CorteReporte::RESTAURANTE_CONSOLIDADO, $this->restaurante))->consulta();
    }

    /** @return array{anuladas: Collection, sinDerecho: Collection} */
    public function alertas(): array
    {
        [$inicio, $fin] = $this->rango();

        return [
            'anuladas' => Tarjeta::with('reserva')->where('estado', Tarjeta::ANULADA)->where('motivo_anulacion', Anulacion::MOTIVO_ICG)
                ->whereBetween('anulada_en', [$inicio, $fin])->orderByDesc('anulada_en')->get(),
            'sinDerecho' => Tarjeta::with('reserva')->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)
                ->whereHas('reserva', fn ($q) => $q->whereNotNull('alerta_cancelacion_en'))->orderBy('id')->get(),
        ];
    }

    public function rechazos(): \Illuminate\Database\Eloquent\Builder
    {
        [$inicio, $fin] = $this->rango();

        return EscaneoRechazado::with('restaurante')->whereBetween('momento', [$inicio, $fin])
            ->when($this->restaurante, fn ($q) => $q->where('restaurante_id', $this->restaurante->id))->latest('momento')->latest('id');
    }

    /** Lo entregado y lo no consumido de una reserva (solo el tablero del hotel). */
    public static function reserva(string $numero): ?array
    {
        $ref = ReservaRef::where('num_reserva', trim($numero))->first();

        if (! $ref) {
            return null;
        }

        $tarjetas = Tarjeta::where('reserva_ref_id', $ref->id)->orderBy('id')->get();
        $entregas = DB::table('consumos as c')
            ->join('tarjeta_lineas as tl', 'tl.id', '=', 'c.tarjeta_linea_id')
            ->join('restaurantes as re', 're.id', '=', 'c.restaurante_id')
            ->whereIn('tl.tarjeta_id', $tarjetas->pluck('id'))->where('c.estado_aprobacion', Consumo::APROBADO)
            ->selectRaw('DATE(c.entregado_en) AS dia, re.nombre AS restaurante, COUNT(*) AS desayunos, SUM(c.costo_usd) AS costo_usd, SUM(c.costo_bs) AS costo_bs')
            ->groupByRaw('DATE(c.entregado_en), c.restaurante_id, re.nombre')->orderBy('dia')->orderBy('restaurante')->get();

        return ['reserva' => $ref, 'tarjetas' => $tarjetas, 'entregas' => $entregas];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function rango(): array
    {
        $inicio = Carbon::create($this->periodo->anio, $this->periodo->mes, 1, 0, 0, 0, config('app.timezone'));

        return [$inicio, $inicio->copy()->endOfMonth()];
    }
}
