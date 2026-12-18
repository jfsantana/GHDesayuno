<?php

namespace App\Support\Pagos;

use App\Mail\AjusteCuadreMail;
use App\Mail\CierrePagoMail;
use App\Models\Ajuste;
use App\Models\CierrePago;
use App\Models\Consumo;
use App\Models\Contingencia;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Restaurante;
use App\Models\Tarjeta;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Dinero;
use App\Support\Icg\IcgGateway;
use App\Support\Tarjetas\NoSePuedeEmitir;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Cierre de pago por restaurante y días (V0.1 R34 a R38, Fase 4.6). Todo en USD; la tasa acordada solo
 * aparece aquí, para el equivalente en Bs del reporte (R31).
 */
class CierresPago
{
    public function __construct(private readonly IcgGateway $icg) {}

    /**
     * Lo que se pagaría: por día, ajustes, por tipo y lo que impide cerrar.
     *
     * @return array{dias: Collection, ajustes: Collection, por_tipo: Collection, desayunos: int, consumos_usd: string, ajustes_usd: string, total_usd: string, pendientes: int, solapes: Collection}
     */
    public function resumen(Restaurante $restaurante, string $desde, string $hasta, ?CierrePago $cierre = null): array
    {
        $consumos = fn () => $this->consumos($restaurante, $desde, $hasta, $cierre);

        $dias = $consumos()->selectRaw('DATE(c.entregado_en) AS dia, COUNT(*) AS desayunos, COALESCE(SUM(c.costo_usd), 0) AS costo_usd')
            ->groupByRaw('DATE(c.entregado_en)')->orderBy('dia')->get();
        $porTipo = $consumos()->join('tarjeta_lineas as tl', 'tl.id', '=', 'c.tarjeta_linea_id')->join('tarjetas as t', 't.id', '=', 'tl.tarjeta_id')
            ->selectRaw('t.tipo, COUNT(*) AS desayunos, COALESCE(SUM(c.costo_usd), 0) AS costo_usd')->groupBy('t.tipo')->get()->keyBy('tipo');
        $ajustes = Ajuste::with('creador')->where('restaurante_id', $restaurante->id)->whereBetween('dia', [$desde, $hasta])
            ->when($cierre, fn ($q) => $q->where('cierre_pago_id', $cierre->id), fn ($q) => $q->whereNull('cierre_pago_id'))
            ->orderBy('dia')->orderBy('id')->get();

        $consumosUsd = Dinero::sumar(...$dias->pluck('costo_usd')->all());
        $ajustesUsd = Dinero::sumar(...$ajustes->pluck('monto_usd')->all());

        return [
            'dias' => $dias,
            'ajustes' => $ajustes,
            'por_tipo' => collect(Tarjeta::TIPOS)->map(fn (string $nombre, string $tipo) => (object) [
                'tipo' => $nombre, 'desayunos' => (int) ($porTipo[$tipo]->desayunos ?? 0), 'costo_usd' => (string) ($porTipo[$tipo]->costo_usd ?? '0.00'),
            ])->values(),
            'desayunos' => (int) $dias->sum('desayunos'),
            'consumos_usd' => $consumosUsd,
            'ajustes_usd' => $ajustesUsd,
            'total_usd' => Dinero::sumar($consumosUsd, $ajustesUsd),
            'pendientes' => $cierre ? 0 : Contingencia::where('restaurante_id', $restaurante->id)->where('estado', Contingencia::PENDIENTE)
                ->whereDate('entregado_en', '>=', $desde)->whereDate('entregado_en', '<=', $hasta)->count(),
            'solapes' => $cierre ? collect() : CierrePago::query()->queTocan($restaurante->id, $desde, $hasta)->orderBy('desde')->get(),
        ];
    }

    /** Cotización del ICG de ese día, solo como referencia (R31). Null si el ICG no responde. */
    public function referencia(string $dia): ?string
    {
        try {
            return $this->icg->tasa(CarbonImmutable::parse($dia))['tasa'] ?? null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Cierra los días del restaurante con la tasa acordada (R34) y avisa por correo (R35).
     *
     * @throws NoSePuedeEmitir
     */
    public function cerrar(Restaurante $restaurante, string $desde, string $hasta, string $tasa, bool $avisarRestaurante, User $usuario): CierrePago
    {
        if ($hasta >= CarbonImmutable::today()->toDateString()) {
            throw new NoSePuedeEmitir('Solo se cierran días anteriores a hoy: el desayuno de hoy sigue abierto.');
        }

        if ((float) $tasa <= 0) {
            throw new NoSePuedeEmitir('Escribe la tasa acordada, mayor que cero.');
        }

        $cierre = DB::transaction(function () use ($restaurante, $desde, $hasta, $tasa, $avisarRestaurante, $usuario) {
            // Un cierre a la vez por restaurante: así nunca quedan dos cierres vigentes sobre el mismo día.
            Restaurante::whereKey($restaurante->id)->lockForUpdate()->first();
            $r = $this->resumen($restaurante, $desde, $hasta);

            if ($r['solapes']->isNotEmpty()) {
                throw new NoSePuedeEmitir('Algunos de esos días ya están pagados ('.$r['solapes']->map->dias()->implode(', ').'). Elige otros días.');
            }

            if ($r['pendientes'] > 0) {
                throw new NoSePuedeEmitir("Hay {$r['pendientes']} contingencia(s) por aprobar en esos días: apruébalas o recházalas antes de cerrar.");
            }

            if ($r['dias']->isEmpty() && $r['ajustes']->isEmpty()) {
                throw new NoSePuedeEmitir('Esos días no tienen desayunos ni ajustes para pagar.');
            }

            $cierre = CierrePago::create([
                'restaurante_id' => $restaurante->id, 'desde' => $desde, 'hasta' => $hasta, 'desayunos' => $r['desayunos'],
                'consumos_usd' => $r['consumos_usd'], 'ajustes_usd' => $r['ajustes_usd'], 'total_usd' => $r['total_usd'],
                'tasa_acordada' => $tasa, 'tasa_referencia' => $this->referencia($hasta), 'total_bs' => self::enBolivares($r['total_usd'], $tasa),
                'aviso_restaurante' => $avisarRestaurante, 'estado' => CierrePago::VIGENTE, 'cerrado_por' => $usuario->id, 'cerrado_en' => now(),
            ]);

            $this->consumos($restaurante, $desde, $hasta)->update(['c.cierre_pago_id' => $cierre->id]);
            Ajuste::whereIn('id', $r['ajustes']->pluck('id'))->update(['cierre_pago_id' => $cierre->id]);

            $this->guardarPdf($cierre);
            Auditor::registrar('CIERRE_PAGO', $cierre, despues: [
                'restaurante' => $restaurante->nombre, 'desde' => $desde, 'hasta' => $hasta, 'desayunos' => $r['desayunos'],
                'total_usd' => $r['total_usd'], 'tasa_acordada' => $tasa, 'huella' => $cierre->huella,
            ], usuarioId: $usuario->id);

            return $cierre;
        });

        $this->avisar($cierre, false);

        return $cierre;
    }

    /**
     * El gerente revierte un cierre, aunque ya esté pagado (R37): los días vuelven a quedar abiertos.
     *
     * @throws NoSePuedeEmitir
     */
    public function revertir(CierrePago $cierre, string $motivo, User $usuario): void
    {
        DB::transaction(function () use ($cierre, $motivo, $usuario) {
            $fila = CierrePago::whereKey($cierre->id)->lockForUpdate()->firstOrFail();

            if (! $fila->vigente()) {
                throw new NoSePuedeEmitir('Ese cierre ya estaba revertido.');
            }

            $fila->update(['estado' => CierrePago::REVERTIDO, 'revertido_por' => $usuario->id, 'revertido_en' => now(), 'motivo_reverso' => trim($motivo)]);
            Consumo::where('cierre_pago_id', $fila->id)->update(['cierre_pago_id' => null]);
            Ajuste::where('cierre_pago_id', $fila->id)->update(['cierre_pago_id' => null]);
            Auditor::registrar('CIERRE_REVERTIDO', $fila, despues: ['dias' => $fila->dias(), 'total_usd' => $fila->total_usd, 'motivo' => trim($motivo)], usuarioId: $usuario->id);
            $cierre->setRawAttributes($fila->getAttributes(), true);
        });

        $this->avisar($cierre, true);
    }

    /**
     * Ajuste de cuadre del financiero a un día no pagado (R38); avisa al gerente por correo.
     *
     * @throws NoSePuedeEmitir
     */
    public function ajustar(Restaurante $restaurante, string $dia, string $monto, string $motivo, User $usuario): Ajuste
    {
        if ($dia > CarbonImmutable::today()->toDateString()) {
            throw new NoSePuedeEmitir('El ajuste no puede ser de un día futuro.');
        }

        $ajuste = DB::transaction(function () use ($restaurante, $dia, $monto, $motivo, $usuario) {
            Restaurante::whereKey($restaurante->id)->lockForUpdate()->first();

            if (CierrePago::diaPagado($restaurante->id, $dia)) {
                throw new NoSePuedeEmitir('Ese día ya está pagado para '.$restaurante->nombre.': el gerente debe revertir el cierre antes de ajustar.');
            }

            $periodo = Periodo::actual(Hotel::findOrFail($restaurante->hotel_id), CarbonImmutable::parse($dia));
            $ajuste = Ajuste::create([
                'periodo_id' => $periodo->id, 'periodo_ajustado_id' => $periodo->id, 'restaurante_id' => $restaurante->id, 'dia' => $dia,
                'monto_usd' => $monto, 'motivo' => trim($motivo), 'creado_por' => $usuario->id,
            ]);
            Auditor::registrar('AJUSTE_CREADO', $ajuste, despues: ['restaurante' => $restaurante->nombre, 'dia' => $dia, 'monto_usd' => $ajuste->monto_usd, 'motivo' => trim($motivo)], usuarioId: $usuario->id);

            return $ajuste;
        });

        $hotel = Hotel::find($restaurante->hotel_id);

        if (filled($hotel?->correo_gerente)) {
            try {
                Mail::to($hotel->correo_gerente)->send(new AjusteCuadreMail($hotel, $ajuste->load(['restaurante', 'creador'])));
            } catch (Throwable $e) {
                Log::error("Ajuste {$ajuste->id}: no se pudo avisar al gerente: {$e->getMessage()}");
                Auditor::registrar('AJUSTE_CORREO_FALLIDO', $ajuste, usuarioId: $usuario->id);
            }
        }

        return $ajuste;
    }

    /** total × tasa, redondeado a 2 decimales sin errores de coma flotante. */
    public static function enBolivares(string $usd, string $tasa): string
    {
        $producto = bcmul($usd, $tasa, 6);
        $ajuste = str_starts_with($producto, '-') ? '-0.005' : '0.005';

        return bcadd($producto, $ajuste, 2);
    }

    /** Contenido del PDF del cierre (el mismo que se guarda, se envía y descarga el restaurante). */
    public function pdf(CierrePago $cierre): string
    {
        $cierre->loadMissing(['restaurante', 'cerrador']);

        return Pdf::loadView('pdf.cierre-pago', [
            'cierre' => $cierre,
            'hotel' => Hotel::find($cierre->restaurante->hotel_id),
            'r' => $this->resumen($cierre->restaurante, $cierre->desde->toDateString(), $cierre->hasta->toDateString(), $cierre),
        ])->setPaper('letter')->output();
    }

    private function guardarPdf(CierrePago $cierre): void
    {
        $contenido = $this->pdf($cierre);
        $archivo = "cierres/{$cierre->id}/".$cierre->nombreArchivo();
        Storage::disk('local')->put($archivo, $contenido);
        $cierre->update(['archivo' => $archivo, 'huella' => hash('sha256', $contenido)]);
    }

    /** Correos del cierre o de su reverso (R35, R37). Si fallan, el cierre sigue igual y queda en la auditoría. */
    private function avisar(CierrePago $cierre, bool $reverso): void
    {
        $cierre->loadMissing('restaurante');
        $hotel = Hotel::find($cierre->restaurante->hotel_id);
        $destinos = array_filter([$hotel?->correo_gerente, $hotel?->correo_financiero, $cierre->aviso_restaurante ? $cierre->restaurante->email : null]);
        $destinos = array_values(array_unique(array_map(fn ($c) => mb_strtolower(trim($c)), $destinos)));
        $accion = $reverso ? 'CIERRE_REVERSO' : 'CIERRE';

        if ($destinos === []) {
            Auditor::registrar("{$accion}_SIN_CORREO", $cierre, usuarioId: null);

            return;
        }

        try {
            Mail::to($destinos)->send(new CierrePagoMail($hotel, $cierre, $reverso, Storage::disk('local')->get($cierre->archivo)));
            Auditor::registrar("{$accion}_CORREO_ENVIADO", $cierre, despues: ['destinatarios' => count($destinos)], usuarioId: null);
        } catch (Throwable $e) {
            Log::error("Cierre {$cierre->id}: no se pudo enviar el correo: {$e->getMessage()}");
            Auditor::registrar("{$accion}_CORREO_FALLIDO", $cierre, despues: ['destinatarios' => count($destinos)], usuarioId: null);
        }
    }

    /** Entregas aprobadas del restaurante en esos días: sin cierre, o las de ese cierre. */
    private function consumos(Restaurante $restaurante, string $desde, string $hasta, ?CierrePago $cierre = null): Builder
    {
        return DB::table('consumos as c')->where('c.restaurante_id', $restaurante->id)->where('c.estado_aprobacion', Consumo::APROBADO)
            ->where('c.entregado_en', '>=', $desde.' 00:00:00')->where('c.entregado_en', '<=', $hasta.' 23:59:59')
            ->when($cierre, fn ($q) => $q->where('c.cierre_pago_id', $cierre->id), fn ($q) => $q->whereNull('c.cierre_pago_id'));
    }
}
