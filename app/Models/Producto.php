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
        'hotel_id', 'tipo', 'codigo', 'codigo_icg', 'nombre', 'precio_venta_usd', 'costo_base_usd', 'version', 'activo', 'cerrado_en',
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

    /** El desayuno que otorga el hotel: hoy hay uno solo (DECISIONES §2.17); si hubiera varios, el primero por código. */
    public static function desayuno(): ?self
    {
        return static::vigentes()->where('activo', true)->where('tipo', self::DESAYUNO)->orderBy('codigo')->first();
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
