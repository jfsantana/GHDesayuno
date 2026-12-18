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

    /**
     * Los códigos de los tipos de comida del hotel, en el orden del día (Fase 4.8: salen de Administración →
     * Tipos de comida; DESAYUNO, ALMUERZO y CENA son los de siempre).
     *
     * @return list<string>
     */
    public static function tipos(bool $soloActivos = false): array
    {
        return TipoComida::codigos($soloActivos);
    }

    /** "desayuno" o "desayunos". */
    public static function singular(string $tipo): string
    {
        return TipoComida::de($tipo)?->singular ?? mb_strtolower($tipo);
    }

    /** "1 desayuno", "3 cenas"; sin cantidad, el plural. */
    public static function nombreTipo(string $tipo, ?int $cantidad = null): string
    {
        $t = TipoComida::de($tipo);
        [$uno, $varios] = $t ? [$t->singular, $t->plural] : [mb_strtolower($tipo), mb_strtolower($tipo)];

        return $cantidad === null ? $varios : $cantidad.' '.($cantidad === 1 ? $uno : $varios);
    }

    /** "del desayuno", "del almuerzo", "de la cena". */
    public static function delTipo(string $tipo): string
    {
        return TipoComida::de($tipo)?->del() ?? 'del '.mb_strtolower($tipo);
    }

    /** "Desayuno", "Almuerzo", "Cena". */
    public static function etiquetaTipo(string $tipo): string
    {
        return TipoComida::de($tipo)?->nombre ?? ucfirst(mb_strtolower($tipo));
    }

    /** Letra de la planilla de contingencia. */
    public static function letra(string $tipo): string
    {
        return TipoComida::de($tipo)?->letra ?? mb_substr($tipo, 0, 1);
    }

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
     * Artículo del ICG => tipo => id de la comida vigente y activa del hotel (Fase 4.7 y 4.8). De aquí sale la
     * comida de cada derecho, por régimen o por consumo, y los artículos de consumo que se piden al ICG.
     * Un régimen puede tener una comida por tipo; un consumo, una sola.
     *
     * @return array<string, array<string, int>>
     */
    public static function articulosIcg(?Hotel $hotel): array
    {
        $mapa = [];

        foreach (static::vigentes()->where('activo', true)->where('hotel_id', $hotel?->id)->whereNotNull('codigo_icg')->orderBy('id')->get(['id', 'codigo_icg', 'tipo']) as $p) {
            $mapa[(string) $p->codigo_icg][$p->tipo] ??= $p->id;
        }

        return $mapa;
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
