<?php

namespace App\Support\Reportes;

use App\Models\Ajuste;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\TasaCambio;
use App\Models\User;
use App\Support\Auditoria\Auditor;
use App\Support\Entregas\Entrega;

/** Ajuste de cuadre del gerente (SPEC §7b): cae siempre en el periodo en curso, nunca en uno que venga del request. */
class Ajustes
{
    public function registrar(Hotel $hotel, int $periodoAjustadoId, int $restauranteId, string $usd, string $motivo, TasaCambio $tasa, User $gerente): Ajuste
    {
        $negativo = str_starts_with($usd, '-');
        $bs = ($negativo ? '-' : '').Entrega::bolivares(ltrim($usd, '-'), (string) $tasa->tasa);

        $ajuste = Ajuste::create([
            'periodo_id' => Periodo::actual($hotel)->id, 'periodo_ajustado_id' => $periodoAjustadoId, 'restaurante_id' => $restauranteId,
            'monto_usd' => $usd, 'tasa_id' => $tasa->id, 'monto_bs' => $bs, 'motivo' => $motivo, 'creado_por' => $gerente->id,
        ]);
        Auditor::registrar('AJUSTE_REGISTRADO', $ajuste, despues: $ajuste->only(['periodo_id', 'periodo_ajustado_id', 'restaurante_id', 'monto_usd', 'monto_bs', 'motivo']));

        return $ajuste;
    }
}
