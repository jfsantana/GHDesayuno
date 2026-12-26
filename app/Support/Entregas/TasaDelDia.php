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
 * Cotización del dólar del ICG (COTIZACIONES). Desde la v0.1 ya no se usa en las entregas (solo USD,
 * V0.1 R30): queda como referencia para la tasa acordada del cierre de pago (Fase 4.6, R31).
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

        $this->refrescar($dia);

        $tasa = TasaCambio::whereDate('fecha', '<=', $fecha)->orderByDesc('fecha')->first();

        if (! $tasa) {
            Auditor::registrar('SIN_TASA', 'tasas_cambio', despues: ['fecha' => $fecha]);
            Log::error("Sin tasa de cambio para {$fecha}: no hay ninguna registrada.");

            throw new SinTasa;
        }

        return $tasa;
    }

    /** Pide al ICG la tasa de ese día a lo sumo cada 10 minutos. */
    public function refrescar(CarbonImmutable $dia): void
    {
        Cache::remember("tasa-icg:{$dia->toDateString()}", now()->addMinutes(10), function () use ($dia) {
            $this->traerDelIcg($dia);

            return true;
        });
    }

    /** Última tasa guardada hasta hoy, después de mirar el ICG (Fase 3.1). */
    public function ultima(): ?TasaCambio
    {
        $hoy = CarbonImmutable::today();
        $this->refrescar($hoy);

        return TasaCambio::whereDate('fecha', '<=', $hoy->toDateString())->orderByDesc('fecha')->first();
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
