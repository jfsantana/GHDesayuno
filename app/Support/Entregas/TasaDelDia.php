<?php

namespace App\Support\Entregas;

use App\Models\TasaCambio;
use App\Support\Auditoria\Auditor;
use App\Support\Icg\IcgGateway;
use App\Support\Icg\IcgNoDisponible;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Tasa con la que se registra el costo en Bs (DECISIONES §2.20): la del día; si no está guardada,
 * se pide al ICG (COTIZACIONES) a lo sumo cada 10 minutos; si el ICG no la tiene, la última.
 */
class TasaDelDia
{
    public function __construct(private readonly IcgGateway $icg) {}

    /** @throws SinTasa */
    public function para(CarbonImmutable $dia): TasaCambio
    {
        $fecha = $dia->toDateString();

        if ($tasa = TasaCambio::whereDate('fecha', $fecha)->first()) {
            return $tasa;
        }

        Cache::remember("tasa-icg:{$fecha}", now()->addMinutes(10), function () use ($dia) {
            $this->traerDelIcg($dia);

            return true;
        });

        $tasa = TasaCambio::whereDate('fecha', '<=', $fecha)->orderByDesc('fecha')->first();

        if (! $tasa) {
            Auditor::registrar('SIN_TASA', 'tasas_cambio', despues: ['fecha' => $fecha]);
            Log::error("Entrega sin tasa de cambio para {$fecha}: no hay ninguna registrada.");

            throw new SinTasa;
        }

        return $tasa;
    }

    /** Guarda la tasa del ICG (la de ese día o la última anterior) si todavía no está. */
    public function traerDelIcg(CarbonImmutable $dia): ?TasaCambio
    {
        try {
            $leida = $this->icg->tasa($dia);
        } catch (IcgNoDisponible) {
            return null;
        }

        if ($leida === null) {
            return null;
        }

        try {
            return TasaCambio::firstOrCreate(
                ['fecha' => $leida['fecha']->toDateString()],
                ['tasa' => $leida['tasa'], 'origen' => TasaCambio::ICG],
            );
        } catch (UniqueConstraintViolationException) {
            return TasaCambio::whereDate('fecha', $leida['fecha']->toDateString())->first();
        }
    }
}
