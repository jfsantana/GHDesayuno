<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorteReporte extends Model
{
    public const RESTAURANTE = 'RESTAURANTE';

    public const HOTEL = 'HOTEL';

    protected $table = 'cortes_reporte';

    protected $fillable = [
        'periodo_id', 'restaurante_id', 'tipo', 'total_usd', 'total_bs', 'archivo', 'huella', 'generado_por', 'generado_en',
    ];

    protected $casts = [
        'total_usd' => 'decimal:2',
        'total_bs' => 'decimal:2',
        'generado_en' => 'datetime',
    ];

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }
}
