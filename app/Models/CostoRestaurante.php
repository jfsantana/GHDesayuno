<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Costo propio de un restaurante para una comida. Un cambio cierra la fila y crea otra. */
class CostoRestaurante extends Model
{
    protected $table = 'costos_restaurante';

    protected $fillable = ['restaurante_id', 'producto_codigo', 'costo_usd', 'vigente_desde', 'cerrado_en', 'creado_por'];

    protected $casts = [
        'costo_usd' => 'decimal:2',
        'vigente_desde' => 'datetime',
        'cerrado_en' => 'datetime',
    ];

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }
}
