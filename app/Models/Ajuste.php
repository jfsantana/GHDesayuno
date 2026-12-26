<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ajuste de cuadre: monto en USD a un día no pagado del restaurante. Desde la v0.1 lo hace el financiero (R38). No toca tarjetas ni comidas. */
class Ajuste extends Model
{
    protected $fillable = [
        'periodo_id', 'periodo_ajustado_id', 'restaurante_id', 'dia', 'monto_usd', 'tasa_id', 'monto_bs', 'motivo', 'cierre_pago_id', 'creado_por',
    ];

    protected $casts = [
        'monto_usd' => 'decimal:2',
        'monto_bs' => 'decimal:2',
        'dia' => 'date',
    ];

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function cierre(): BelongsTo
    {
        return $this->belongsTo(CierrePago::class, 'cierre_pago_id');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    public function periodoAjustado(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_ajustado_id');
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }

    public function tasa(): BelongsTo
    {
        return $this->belongsTo(TasaCambio::class, 'tasa_id');
    }
}
