<?php

namespace App\Support\Tableros;

use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\CorreccionConsumo;
use App\Models\EscaneoRechazado;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\ReservaRef;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Support\Dinero;
use App\Support\Tarjetas\Anulacion;
use App\Support\Tarjetas\Conciliacion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Indicadores de los tableros, por semana y solo en USD (V0.1 R30 y R32). Solo consultan.
 * Con restaurante, todo se limita a ese restaurante.
 */
class Tablero
{
    public const POR_PAGINA = 15;

    public function __construct(public readonly Periodo $periodo, public readonly ?Restaurante $restaurante = null) {}

    /** Semana pedida en el selector (código AAAA-Snn); si no existe, la en curso. */
    public static function periodoElegido(Hotel $hotel, ?string $codigo): Periodo
    {
        $actual = Periodo::actual($hotel);

        if ($codigo && preg_match('/^\d{4}-S\d{2}$/', $codigo)) {
            return Periodo::semanas()->where('hotel_id', $hotel->id)->where('codigo', $codigo)->first() ?? $actual;
        }

        return $actual;
    }

    /** @return Collection<int, Periodo> */
    public static function periodos(Hotel $hotel): Collection
    {
        return Periodo::semanas()->where('hotel_id', $hotel->id)->orderByDesc('inicio')->get();
    }

    private function consumos(): Builder
    {
        return DB::table('consumos as c')->where('c.periodo_id', $this->periodo->id)->where('c.estado_aprobacion', Consumo::APROBADO)
            ->when($this->restaurante, fn ($q) => $q->where('c.restaurante_id', $this->restaurante->id));
    }

    /** Desayunos, costo y (solo para el hotel) precio de referencia y diferencia, en USD. */
    public function resumen(): object
    {
        $r = $this->consumos()->selectRaw('COUNT(*) AS desayunos, COALESCE(SUM(c.costo_usd), 0) AS costo_usd, COALESCE(SUM(c.precio_venta_usd), 0) AS precio_usd')->first();
        $r->desayunos = (int) $r->desayunos;
        $r->dif_usd = Dinero::sumar($r->precio_usd, -1 * (float) $r->costo_usd);

        return $r;
    }

    /** Las 12 semanas que terminan en la elegida, de la más vieja a la más nueva. */
    public function ultimas12(): Collection
    {
        $inicio = $this->periodo->rango()[0];
        $semanas = collect(range(11, 0))->map(fn (int $atras) => $inicio->subWeeks($atras));
        $codigos = $semanas->map(fn ($d) => Periodo::codigoDe($d));

        $datos = DB::table('consumos as c')->join('periodos as p', 'p.id', '=', 'c.periodo_id')
            ->where('p.hotel_id', $this->periodo->hotel_id)->whereIn('p.codigo', $codigos)->where('c.estado_aprobacion', Consumo::APROBADO)
            ->when($this->restaurante, fn ($q) => $q->where('c.restaurante_id', $this->restaurante->id))
            ->selectRaw('p.codigo, COUNT(*) AS desayunos, SUM(c.costo_usd) AS costo_usd')->groupBy('p.codigo')->get()->keyBy('codigo');

        return $semanas->map(fn ($d) => (object) [
            'codigo' => $codigo = Periodo::codigoDe($d),
            'descripcion' => 'Del '.$d->format('d/m').' al '.$d->addDays(6)->format('d/m/Y'),
            'desayunos' => (int) ($datos[$codigo]->desayunos ?? 0),
            'costo_usd' => (string) ($datos[$codigo]->costo_usd ?? '0.00'),
        ]);
    }

    /** A pagar por restaurante en vivo: consumos aprobados más ajustes de la semana. */
    public function aPagar(): Collection
    {
        // Pagado: lo que ya está en un cierre de pago vigente (V0.1 R34, Fase 4.6).
        $consumos = $this->consumos()->selectRaw('c.restaurante_id, COUNT(*) AS desayunos, SUM(c.costo_usd) AS usd,
                SUM(CASE WHEN c.cierre_pago_id IS NULL THEN 0 ELSE c.costo_usd END) AS pagado')->groupBy('c.restaurante_id');
        $ajustes = DB::table('ajustes')->where('periodo_id', $this->periodo->id)
            ->selectRaw('restaurante_id, SUM(monto_usd) AS usd, SUM(CASE WHEN cierre_pago_id IS NULL THEN 0 ELSE monto_usd END) AS pagado')->groupBy('restaurante_id');

        return DB::table('restaurantes as re')->where('re.hotel_id', $this->periodo->hotel_id)
            ->leftJoinSub($consumos, 'cs', 'cs.restaurante_id', '=', 're.id')
            ->leftJoinSub($ajustes, 'aj', 'aj.restaurante_id', '=', 're.id')
            ->where(fn ($q) => $q->where('re.activo', true)->orWhereNotNull('cs.restaurante_id')->orWhereNotNull('aj.restaurante_id'))
            ->selectRaw('re.nombre AS restaurante, COALESCE(cs.desayunos, 0) AS desayunos, COALESCE(cs.usd, 0) AS costo_usd,
                COALESCE(aj.usd, 0) AS ajustes_usd, COALESCE(cs.usd, 0) + COALESCE(aj.usd, 0) AS total_usd,
                COALESCE(cs.pagado, 0) + COALESCE(aj.pagado, 0) AS pagado_usd,
                COALESCE(cs.usd, 0) + COALESCE(aj.usd, 0) - COALESCE(cs.pagado, 0) - COALESCE(aj.pagado, 0) AS pendiente_usd')
            ->orderBy('re.nombre')->get();
    }

    public function totalAPagar(): object
    {
        $filas = $this->aPagar();

        return (object) [
            'desayunos' => (int) $filas->sum('desayunos'),
            'costo_usd' => Dinero::sumar(...$filas->pluck('costo_usd')->all()),
            'ajustes_usd' => Dinero::sumar(...$filas->pluck('ajustes_usd')->all()),
            'total_usd' => Dinero::sumar(...$filas->pluck('total_usd')->all()),
            'pagado_usd' => Dinero::sumar(...$filas->pluck('pagado_usd')->all()),
            'pendiente_usd' => Dinero::sumar(...$filas->pluck('pendiente_usd')->all()),
        ];
    }

    /** Contingencias por aprobar (todas las pendientes, del restaurante si aplica). */
    public function contingenciasPendientes(): object
    {
        $q = Contingencia::where('estado', Contingencia::PENDIENTE)->when($this->restaurante, fn ($q) => $q->where('restaurante_id', $this->restaurante->id));

        return (object) ['lineas' => (clone $q)->count(), 'desayunos' => (int) $q->sum('cantidad')];
    }

    /**
     * Desayunos, costo y precio por tipo de ticket (V0.1 R28, Fase 4.4). Suma lo mismo que el resumen:
     * todos se pagan igual; solo se separan.
     */
    public function porTipo(): Collection
    {
        $datos = $this->consumos()->join('tarjeta_lineas as tl', 'tl.id', '=', 'c.tarjeta_linea_id')->join('tarjetas as t', 't.id', '=', 'tl.tarjeta_id')
            ->selectRaw('t.tipo, COUNT(*) AS desayunos, COALESCE(SUM(c.costo_usd), 0) AS costo_usd, COALESCE(SUM(c.precio_venta_usd), 0) AS precio_usd')
            ->groupBy('t.tipo')->get()->keyBy('tipo');

        return collect(Tarjeta::TIPOS)->map(fn (string $nombre, string $tipo) => (object) [
            'tipo' => $nombre,
            'desayunos' => (int) ($datos[$tipo]->desayunos ?? 0),
            'costo_usd' => (string) ($datos[$tipo]->costo_usd ?? '0.00'),
            'precio_usd' => (string) ($datos[$tipo]->precio_usd ?? '0.00'),
        ])->values();
    }

    /** Tarjetas vencidas en la semana con desayunos sin usar, valorados al costo base en USD. */
    public function noConsumidos(): Collection
    {
        return Tarjeta::with(['reserva', 'lineas.producto'])->where('estado', Tarjeta::VENCIDA)
            ->whereBetween('vencida_en', $this->periodo->rango())->where('desayunos_no_consumidos', '>', 0)
            ->orderBy('vencida_en')->get()
            ->map(fn (Tarjeta $t) => [
                'reserva' => $t->reserva?->num_reserva, 'tipo' => $t->nombreTipo(), 'vencida' => $t->vencida_en->format('d/m/Y'), 'desayunos' => $t->desayunos_no_consumidos,
                'usd' => Dinero::decimal(Dinero::centavos($t->lineas->first()?->producto?->costo_base_usd ?? 0) * $t->desayunos_no_consumidos),
            ]);
    }

    /** Tabla por día del restaurante (paginable). */
    public function porDia(): Builder
    {
        return $this->consumos()
            ->selectRaw('DATE(c.entregado_en) AS dia, COUNT(DISTINCT c.tarjeta_linea_id, c.entregado_en) AS entregas, COUNT(*) AS desayunos, SUM(c.costo_usd) AS costo_usd')
            ->groupByRaw('DATE(c.entregado_en)')->orderBy('dia');
    }

    /** @return array{anuladas: Collection, sinDerecho: Collection, porConciliar: Collection} */
    public function alertas(): array
    {
        return [
            'anuladas' => Tarjeta::with('reserva')->where('estado', Tarjeta::ANULADA)->where('motivo_anulacion', Anulacion::MOTIVO_ICG)
                ->whereBetween('anulada_en', $this->periodo->rango())->orderByDesc('anulada_en')->get(),
            'sinDerecho' => Tarjeta::with('reserva')->whereIn('estado', Tarjeta::ESTADOS_ACTIVOS)
                ->whereHas('reserva', fn ($q) => $q->whereNotNull('alerta_cancelacion_en'))->orderBy('id')->get(),
            // Contingencias cuya habitación ya tiene ticket y recepción aún no concilia (R29).
            'porConciliar' => Conciliacion::pendientes(),
            // Regímenes cuyo artículo del ICG no es de ninguna comida de ese tipo (Fases 4.7 y 4.8): no dan esa comida.
            'sinComida' => DB::table('derechos')->where('sin_comida', true)->whereDate('hasta', '>=', now()->toDateString())
                ->selectRaw('articulo_icg, regimen, tipo, COUNT(DISTINCT reserva_habitacion_id) AS habitaciones')
                ->groupBy('articulo_icg', 'regimen', 'tipo')->orderBy('articulo_icg')->orderByRaw("FIELD(tipo, 'DESAYUNO', 'ALMUERZO', 'CENA')")->get(),
        ];
    }

    /** Entregas corregidas por los restaurantes en la semana (Fase 4.8): anuladas o cambiadas de comida. */
    public function correcciones(): \Illuminate\Database\Eloquent\Builder
    {
        return CorreccionConsumo::with(['restaurante', 'productoAntes', 'productoDespues', 'usuario', 'consumo.linea.tarjeta'])
            ->whereBetween('created_at', $this->periodo->rango())
            ->when($this->restaurante, fn ($q) => $q->where('restaurante_id', $this->restaurante->id))->latest('id');
    }

    public function rechazos(): \Illuminate\Database\Eloquent\Builder
    {
        return EscaneoRechazado::with('restaurante')->whereBetween('momento', $this->periodo->rango())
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
            ->selectRaw('DATE(c.entregado_en) AS dia, re.nombre AS restaurante, COUNT(*) AS desayunos, SUM(c.costo_usd) AS costo_usd')
            ->groupByRaw('DATE(c.entregado_en), c.restaurante_id, re.nombre')->orderBy('dia')->orderBy('restaurante')->get();

        return ['reserva' => $ref, 'tarjetas' => $tarjetas, 'entregas' => $entregas];
    }
}
