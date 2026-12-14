<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ajuste de cuadre: monto en USD escrito a mano por el gerente. No toca tarjetas ni comidas. */
class Ajuste extends Model
{
    protected $fillable = [
        'periodo_id', 'periodo_ajustado_id', 'restaurante_id', 'monto_usd', 'tasa_id', 'monto_bs', 'motivo', 'creado_por',
    ];

    protected $casts = [
        'monto_usd' => 'decimal:2',
        'monto_bs' => 'decimal:2',
    ];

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
