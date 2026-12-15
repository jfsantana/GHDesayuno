<?php

namespace App\Support\Reportes;

use App\Models\Ajuste;
use App\Models\Consumo;
use App\Models\CorteReporte;
use App\Models\Periodo;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Support\Entregas\Entrega;
use App\Support\Entregas\SinTasa;
use App\Support\Entregas\TasaDelDia;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Los 5 reportes del periodo (DECISIONES §2.23, docs/PROPUESTA-FASE-3.2.md). Solo consumos APROBADOS,
 * una línea por entrega. La misma definición sirve para la pantalla (paginada) y para el PDF (completo).
 */
class Reporte
{
    public const POR_PAGINA = 15;

    public function __construct(public readonly Periodo $periodo, public readonly string $tipo, public readonly ?Restaurante $restaurante = null) {}

    public static function titulo(string $tipo): string
    {
        return [
            CorteReporte::RESTAURANTE_CONSOLIDADO => 'Consolidado del restaurante',
            CorteReporte::RESTAURANTE_DETALLE => 'Detalle del restaurante',
            CorteReporte::HOTEL_CONCILIACION => 'Conciliación completa del hotel',
            CorteReporte::HOTEL_CANTIDADES => 'Conciliación de cantidades',
            CorteReporte::HOTEL_DINERO => 'Conciliación de dinero',
        ][$tipo];
    }

    public function esDeRestaurante(): bool
    {
        return in_array($this->tipo, CorteReporte::TIPOS_RESTAURANTE, true);
    }

    /** @return list<array{0: string, 1: string, 2: string}> título, campo y formato (texto, entero, dinero, tasa, dia, fechahora, registro) */
    public function columnas(): array
    {
        return match ($this->tipo) {
            CorteReporte::RESTAURANTE_CONSOLIDADO => [['Día', 'dia', 'dia'], ['Entregas', 'entregas', 'entero'], ['Desayunos', 'desayunos', 'entero'], ['Costo USD', 'costo_usd', 'dinero'], ['Tasa', 'tasa', 'tasa'], ['Costo Bs', 'costo_bs', 'dinero']],
            CorteReporte::RESTAURANTE_DETALLE => [['Fecha y hora', 'entregado_en', 'fechahora'], ['Reserva', 'reserva', 'texto'], ['Desayunos', 'desayunos', 'entero'], ['Costo USD', 'costo_usd', 'dinero'], ['Tasa', 'tasa', 'tasa'], ['Costo Bs', 'costo_bs', 'dinero'], ['Registrado por', 'origen', 'registro']],
            CorteReporte::HOTEL_CONCILIACION => [['Día', 'dia', 'dia'], ['Restaurante', 'restaurante', 'texto'], ['Desayunos', 'desayunos', 'entero'], ['Precio USD', 'precio_usd', 'dinero'], ['Precio Bs', 'precio_bs', 'dinero'], ['Costo USD', 'costo_usd', 'dinero'], ['Costo Bs', 'costo_bs', 'dinero'], ['Diferencia USD', 'dif_usd', 'dinero'], ['Diferencia Bs', 'dif_bs', 'dinero'], ['Tasa', 'tasa', 'tasa']],
            CorteReporte::HOTEL_CANTIDADES => [['Día', 'dia', 'dia'], ['Restaurante', 'restaurante', 'texto'], ['Entregas', 'entregas', 'entero'], ['Escaneados', 'escaneados', 'entero'], ['Contingencia', 'contingencia', 'entero'], ['Desayunos', 'desayunos', 'entero']],
            CorteReporte::HOTEL_DINERO => [['Restaurante', 'restaurante', 'texto'], ['Desayunos', 'desayunos', 'entero'], ['Consumos USD', 'costo_usd', 'dinero'], ['Consumos Bs', 'costo_bs', 'dinero'], ['Ajustes USD', 'ajustes_usd', 'dinero'], ['Ajustes Bs', 'ajustes_bs', 'dinero'], ['Total a pagar USD', 'total_usd', 'dinero'], ['Total a pagar Bs', 'total_bs', 'dinero']],
        };
    }

    public static function esNumerica(string $formato): bool
    {
        return in_array($formato, ['entero', 'dinero', 'tasa'], true);
    }

    /** Campos que se suman en el total de la página y en el total general. */
    private function sumables(): array
    {
        return collect($this->columnas())->filter(fn ($c) => in_array($c[2], ['entero', 'dinero'], true))->pluck(1)->all();
    }

    /** Consulta de las líneas principales, ordenada. */
    public function consulta(): Builder
    {
        return match ($this->tipo) {
            CorteReporte::RESTAURANTE_CONSOLIDADO, CorteReporte::HOTEL_CONCILIACION, CorteReporte::HOTEL_CANTIDADES => $this->porDia(),
            CorteReporte::RESTAURANTE_DETALLE => $this->entregas(),
            CorteReporte::HOTEL_DINERO => $this->porRestaurante(),
        };
    }

    public function fila(object $r): array
    {
        return array_map(fn ($c) => $this->celda($c[2], $r->{$c[1]} ?? null, $r), $this->columnas());
    }

    /** Fila de totales: solo las columnas sumables, con la etiqueta en la primera. */
    public function filaTotal(string $etiqueta, object $s): array
    {
        $sumables = $this->sumables();
        $celdas = array_map(fn ($c) => in_array($c[1], $sumables, true) ? $this->celda($c[2], $s->{$c[1]}, $s) : '', $this->columnas());
        $celdas[0] = $etiqueta;

        return $celdas;
    }

    private function celda(string $formato, $v, object $r): string
    {
        return match ($formato) {
            'entero' => (string) (int) $v,
            'dinero' => self::dinero($v),
            'tasa' => self::tasa($v),
            'dia' => self::dia($v),
            'fechahora' => $v ? Carbon::parse($v)->format('d/m/Y H:i') : '',
            'registro' => $v === Consumo::CONTINGENCIA
                ? 'Contingencia '.substr((string) $r->entregado_en, 0, 7).": cargó {$r->cargado}, aprobó ".($r->aprobado ?? '—')
                : 'Escaneó '.($r->escaneado ?? '—'),
            default => (string) $v,
        };
    }

    /** Suma de las filas de una página (en PHP, solo lo que se ve). */
    public function sumaDe(iterable $filas): object
    {
        $suma = array_fill_keys($this->sumables(), '0');

        foreach ($filas as $f) {
            foreach ($suma as $campo => $v) {
                $suma[$campo] = self::sumar($v, (string) $f->{$campo});
            }
        }

        return (object) $suma;
    }

    /** Total general del periodo, calculado en la base sobre todas las líneas. */
    public function totalGeneral(): object
    {
        $select = collect($this->sumables())->map(fn ($c) => "COALESCE(SUM({$c}), 0) AS {$c}")->implode(', ');

        return DB::query()->fromSub($this->consulta()->reorder(), 'x')->selectRaw($select)->first();
    }

    /**
     * Secciones al final: contingencias de meses anteriores, ajustes, no consumidos y el total a cobrar o pagar.
     *
     * @return list<array{titulo: string, columnas: list<array{0: string, 1: string}>, filas: list<list<mixed>>, nota?: string}>
     */
    public function secciones(): array
    {
        $secciones = [];
        $anteriores = $this->anteriores();
        $ajustes = $this->ajustes();

        if (in_array($this->tipo, [CorteReporte::RESTAURANTE_CONSOLIDADO, CorteReporte::HOTEL_CONCILIACION, CorteReporte::HOTEL_CANTIDADES], true) && $anteriores->isNotEmpty()) {
            $secciones[] = $this->tipo === CorteReporte::HOTEL_CANTIDADES
                ? ['titulo' => 'Contingencias de meses anteriores aprobadas en este periodo', 'columnas' => [['Artículo', 'texto'], ['Restaurante', 'texto'], ['Desayunos', 'entero']],
                    'filas' => $anteriores->map(fn ($a) => ["Contingencia {$a->mes}", $a->restaurante, $a->desayunos])->all()]
                : ['titulo' => 'Contingencias de meses anteriores aprobadas en este periodo', 'columnas' => [['Artículo', 'texto'], ['Restaurante', 'texto'], ['Desayunos', 'entero'], ['Costo USD', 'dinero'], ['Tasa', 'tasa'], ['Costo Bs', 'dinero']],
                    'filas' => $anteriores->map(fn ($a) => ["Contingencia {$a->mes}", $a->restaurante, $a->desayunos, self::dinero($a->costo_usd), self::tasa($a->tasa), self::dinero($a->costo_bs)])->all()];
        }

        if ($this->tipo !== CorteReporte::HOTEL_CANTIDADES && $this->tipo !== CorteReporte::HOTEL_DINERO && $ajustes->isNotEmpty()) {
            $secciones[] = ['titulo' => 'Ajustes de cuadre', 'columnas' => [['Artículo', 'texto'], ['Restaurante', 'texto'], ['Motivo', 'texto'], ['USD', 'dinero'], ['Tasa', 'tasa'], ['Bs', 'dinero']],
                'filas' => $ajustes->map(fn (Ajuste $a) => ["Ajuste {$a->periodoAjustado->codigo}", $a->restaurante->nombre, $a->motivo, self::dinero($a->monto_usd), self::tasa($a->tasa->tasa), self::dinero($a->monto_bs)])->all()];
        }

        if (in_array($this->tipo, [CorteReporte::HOTEL_CANTIDADES, CorteReporte::HOTEL_DINERO], true)) {
            $nc = $this->noConsumidos();
            $filas = $this->tipo === CorteReporte::HOTEL_CANTIDADES
                ? $nc->map(fn ($n) => [$n['reserva'], $n['vencida'], $n['desayunos']])->all()
                : [['Desayunos no consumidos', $nc->sum('desayunos'), self::dinero($nc->reduce(fn ($s, $n) => self::sumar($s, $n['usd']), '0')), self::dinero($nc->reduce(fn ($s, $n) => self::sumar($s, $n['bs']), '0'))]];
            $secciones[] = [
                'titulo' => 'Desayunos no consumidos (a favor del hotel)',
                'columnas' => $this->tipo === CorteReporte::HOTEL_CANTIDADES
                    ? [['Reserva', 'texto'], ['Tarjeta vencida el', 'texto'], ['Desayunos', 'entero']]
                    : [['Concepto', 'texto'], ['Desayunos', 'entero'], ['Valor al costo USD', 'dinero'], ['Valor al costo Bs', 'dinero']],
                'filas' => $filas,
                'nota' => 'De las tarjetas que vencieron este mes por check-out. Solo información: no se pagan al restaurante.',
            ];
        }

        $t = $this->totales();
        $secciones[] = $this->tipo === CorteReporte::HOTEL_CANTIDADES
            ? ['titulo' => 'Total de desayunos entregados', 'columnas' => [['Concepto', 'texto'], ['Desayunos', 'entero']], 'filas' => [['Total del periodo', $t['desayunos']]]]
            : ['titulo' => $this->esDeRestaurante() ? 'Total a cobrar' : 'Total a pagar a los restaurantes', 'columnas' => [['Concepto', 'texto'], ['Desayunos', 'entero'], ['USD', 'dinero'], ['Bs', 'dinero']],
                'filas' => [['Consumos aprobados más ajustes', $t['desayunos'], self::dinero($t['usd']), self::dinero($t['bs'])]]];

        return $secciones;
    }

    /** Totales del reporte para `cortes_reporte`: consumos aprobados del periodo más ajustes. */
    public function totales(): array
    {
        $c = $this->base()->selectRaw('COUNT(*) AS desayunos, COALESCE(SUM(c.costo_usd), 0) AS usd, COALESCE(SUM(c.costo_bs), 0) AS bs')->first();

        if ($this->tipo === CorteReporte::HOTEL_CANTIDADES) {
            return ['desayunos' => (int) $c->desayunos, 'usd' => '0.00', 'bs' => '0.00'];
        }

        $a = Ajuste::where('periodo_id', $this->periodo->id)->when($this->restaurante, fn ($q) => $q->where('restaurante_id', $this->restaurante->id))
            ->selectRaw('COALESCE(SUM(monto_usd), 0) AS usd, COALESCE(SUM(monto_bs), 0) AS bs')->first();

        return ['desayunos' => (int) $c->desayunos, 'usd' => self::sumar($c->usd, $a->usd), 'bs' => self::sumar($c->bs, $a->bs)];
    }

    // --- Consultas -------------------------------------------------------------------------------

    private function base(): Builder
    {
        return DB::table('consumos as c')
            ->where('c.periodo_id', $this->periodo->id)
            ->where('c.estado_aprobacion', Consumo::APROBADO)
            ->when($this->restaurante, fn ($q) => $q->where('c.restaurante_id', $this->restaurante->id));
    }

    private function delMes(Builder $q, bool $delMes = true): Builder
    {
        return $q->whereRaw("DATE_FORMAT(c.entregado_en, '%Y-%m') ".($delMes ? '=' : '<>').' ?', [$this->periodo->codigo]);
    }

    private function porDia(): Builder
    {
        return $this->delMes($this->base())
            ->join('restaurantes as re', 're.id', '=', 'c.restaurante_id')
            ->join('tasas_cambio as tc', 'tc.id', '=', 'c.tasa_id')
            ->selectRaw("DATE(c.entregado_en) AS dia, re.nombre AS restaurante, tc.tasa,
                COUNT(DISTINCT c.tarjeta_linea_id, c.entregado_en) AS entregas, COUNT(*) AS desayunos,
                SUM(c.origen = 'ESCANEO') AS escaneados, SUM(c.origen = 'CONTINGENCIA') AS contingencia,
                SUM(c.costo_usd) AS costo_usd, SUM(c.costo_bs) AS costo_bs,
                SUM(c.precio_venta_usd) AS precio_usd, ROUND(SUM(c.precio_venta_usd) * tc.tasa, 2) AS precio_bs,
                SUM(c.precio_venta_usd) - SUM(c.costo_usd) AS dif_usd, ROUND(SUM(c.precio_venta_usd) * tc.tasa, 2) - SUM(c.costo_bs) AS dif_bs")
            ->groupByRaw('DATE(c.entregado_en), c.restaurante_id, re.nombre, c.tasa_id, tc.tasa')
            ->orderBy('dia')->orderBy('restaurante');
    }

    private function entregas(): Builder
    {
        return $this->base()
            ->join('tarjeta_lineas as tl', 'tl.id', '=', 'c.tarjeta_linea_id')
            ->join('tarjetas as t', 't.id', '=', 'tl.tarjeta_id')
            ->join('reservas_ref as r', 'r.id', '=', 't.reserva_ref_id')
            ->join('tasas_cambio as tc', 'tc.id', '=', 'c.tasa_id')
            ->leftJoin('users as ue', 'ue.id', '=', 'c.escaneado_por')
            ->leftJoin('users as uc', 'uc.id', '=', 'c.cargado_por')
            ->leftJoin('users as ua', 'ua.id', '=', 'c.aprobado_por')
            ->selectRaw('MIN(c.id) AS id, c.entregado_en, r.num_reserva AS reserva, c.origen, ue.name AS escaneado, uc.name AS cargado, ua.name AS aprobado,
                tc.tasa, COUNT(*) AS desayunos, SUM(c.costo_usd) AS costo_usd, SUM(c.costo_bs) AS costo_bs')
            ->groupBy('c.entregado_en', 'c.tarjeta_linea_id', 'r.num_reserva', 'c.origen', 'c.escaneado_por', 'ue.name', 'c.cargado_por', 'uc.name',
                'c.aprobado_por', 'ua.name', 'c.contingencia_id', 'c.tasa_id', 'tc.tasa')
            ->orderBy('c.entregado_en')->orderBy('id');
    }

    private function porRestaurante(): Builder
    {
        $consumos = $this->base()->selectRaw('c.restaurante_id, COUNT(*) AS desayunos, SUM(c.costo_usd) AS usd, SUM(c.costo_bs) AS bs')->groupBy('c.restaurante_id');
        $ajustes = DB::table('ajustes')->where('periodo_id', $this->periodo->id)
            ->selectRaw('restaurante_id, SUM(monto_usd) AS usd, SUM(monto_bs) AS bs')->groupBy('restaurante_id');

        return DB::table('restaurantes as re')
            ->where('re.hotel_id', $this->periodo->hotel_id)
            ->leftJoinSub($consumos, 'cs', 'cs.restaurante_id', '=', 're.id')
            ->leftJoinSub($ajustes, 'aj', 'aj.restaurante_id', '=', 're.id')
            ->where(fn ($q) => $q->where('re.activo', true)->orWhereNotNull('cs.restaurante_id')->orWhereNotNull('aj.restaurante_id'))
            ->selectRaw('re.nombre AS restaurante, COALESCE(cs.desayunos, 0) AS desayunos, COALESCE(cs.usd, 0) AS costo_usd, COALESCE(cs.bs, 0) AS costo_bs,
                COALESCE(aj.usd, 0) AS ajustes_usd, COALESCE(aj.bs, 0) AS ajustes_bs,
                COALESCE(cs.usd, 0) + COALESCE(aj.usd, 0) AS total_usd, COALESCE(cs.bs, 0) + COALESCE(aj.bs, 0) AS total_bs')
            ->orderBy('re.nombre');
    }

    /** Contingencias de meses anteriores aprobadas dentro de este periodo ("Contingencia AAAA-MM"). */
    private function anteriores()
    {
        return $this->delMes($this->base(), false)
            ->join('restaurantes as re', 're.id', '=', 'c.restaurante_id')
            ->join('tasas_cambio as tc', 'tc.id', '=', 'c.tasa_id')
            ->selectRaw("DATE_FORMAT(c.entregado_en, '%Y-%m') AS mes, re.nombre AS restaurante, tc.tasa, COUNT(*) AS desayunos,
                SUM(c.costo_usd) AS costo_usd, SUM(c.costo_bs) AS costo_bs")
            ->groupByRaw("DATE_FORMAT(c.entregado_en, '%Y-%m'), c.restaurante_id, re.nombre, c.tasa_id, tc.tasa")
            ->orderBy('mes')->orderBy('restaurante')->get();
    }

    private function ajustes()
    {
        return Ajuste::with(['periodoAjustado', 'restaurante', 'tasa'])->where('periodo_id', $this->periodo->id)
            ->when($this->restaurante, fn ($q) => $q->where('restaurante_id', $this->restaurante->id))->orderBy('id')->get();
    }

    /** Tarjetas vencidas en el mes con desayunos sin usar, valorados al costo base con la tasa de ese día. */
    public function noConsumidos()
    {
        $inicio = Carbon::create($this->periodo->anio, $this->periodo->mes, 1, 0, 0, 0, config('app.timezone'));

        return Tarjeta::with(['reserva', 'lineas.producto'])->where('estado', Tarjeta::VENCIDA)
            ->whereBetween('vencida_en', [$inicio, $inicio->copy()->endOfMonth()])->where('desayunos_no_consumidos', '>', 0)
            ->orderBy('vencida_en')->get()
            ->map(function (Tarjeta $t) {
                $usd = self::multiplicar((string) ($t->lineas->first()?->producto?->costo_base_usd ?? '0'), $t->desayunos_no_consumidos);
                try {
                    $tasa = app(TasaDelDia::class)->para(CarbonImmutable::parse($t->vencida_en->toDateString()));
                } catch (SinTasa) {
                    $tasa = null;
                }

                return [
                    'reserva' => $t->reserva->num_reserva, 'vencida' => $t->vencida_en->format('d/m/Y'), 'desayunos' => $t->desayunos_no_consumidos,
                    'usd' => $usd, 'bs' => $tasa ? Entrega::bolivares($usd, (string) $tasa->tasa) : '0.00',
                ];
            });
    }

    // --- Formato y aritmética en centavos ---------------------------------------------------------

    public static function dinero($v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }

    public static function tasa($v): string
    {
        return $v === null ? '' : number_format((float) $v, 4, ',', '.');
    }

    private static function dia(?string $v): string
    {
        return $v ? Carbon::parse($v)->format('d/m/Y') : '';
    }

    private static function centavos(string $v): int
    {
        $neg = str_starts_with(trim($v), '-');
        [$e, $d] = array_pad(explode('.', ltrim(trim($v), '-')), 2, '');
        $c = (int) $e * 100 + (int) str_pad(substr($d, 0, 2), 2, '0');

        return $neg ? -$c : $c;
    }

    private static function texto(int $c): string
    {
        $neg = $c < 0;
        $c = abs($c);

        return ($neg ? '-' : '').intdiv($c, 100).'.'.str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function sumar(string ...$valores): string
    {
        $esEntero = collect($valores)->every(fn ($v) => ! str_contains($v, '.'));

        if ($esEntero) {
            return (string) array_sum(array_map('intval', $valores));
        }

        return self::texto(array_sum(array_map(fn ($v) => self::centavos($v), $valores)));
    }

    private static function multiplicar(string $usd, int $n): string
    {
        return self::texto(self::centavos($usd) * $n);
    }
}
