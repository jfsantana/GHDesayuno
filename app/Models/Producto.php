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
        'hotel_id', 'tipo', 'codigo', 'codigo_icg', 'descripcion_icg', 'nombre', 'precio_venta_usd', 'costo_base_usd', 'version', 'activo', 'cerrado_en',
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

    /**
     * Artículo del ICG => id de la comida vigente y activa del hotel (Fase 4.7). De aquí sale la comida de cada
     * desayuno, por régimen o por consumo, y los artículos de consumo que se piden al ICG.
     *
     * @return array<string, int>
     */
    public static function articulosIcg(?Hotel $hotel): array
    {
        return static::vigentes()->where('activo', true)->where('hotel_id', $hotel?->id)->whereNotNull('codigo_icg')
            ->orderBy('id')->get(['id', 'codigo_icg'])->mapWithKeys(fn (self $p) => [(string) $p->codigo_icg => $p->id])->all();
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
