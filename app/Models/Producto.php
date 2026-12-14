<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comida. Precio de venta al huésped y costo base que se paga al restaurante.
 * Un cambio de precio o costo cierra la fila y crea una versión nueva con el mismo código.
 */
class Producto extends Model
{
    public const DESAYUNO = 'DESAYUNO';

    public const ALMUERZO = 'ALMUERZO';

    public const CENA = 'CENA';

    public const OTRO = 'OTRO';

    public const TIPOS = [self::DESAYUNO, self::ALMUERZO, self::CENA, self::OTRO];

    protected $fillable = [
        'hotel_id', 'tipo', 'codigo', 'nombre', 'precio_venta_usd', 'costo_base_usd', 'version', 'activo', 'cerrado_en',
    ];

    protected $casts = [
        'precio_venta_usd' => 'decimal:2',
        'costo_base_usd' => 'decimal:2',
        'version' => 'integer',
        'activo' => 'boolean',
        'cerrado_en' => 'datetime',
    ];

    /** Versiones vigentes (no cerradas). */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->whereNull('cerrado_en');
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
