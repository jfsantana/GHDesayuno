<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Cierre de pago de un restaurante por días, con la tasa acordada (V0.1 R34 a R37, Fase 4.6). */
class CierrePago extends Model
{
    public const VIGENTE = 'VIGENTE';

    public const REVERTIDO = 'REVERTIDO';

    protected $table = 'cierres_pago';

    protected $fillable = [
        'restaurante_id', 'desde', 'hasta', 'desayunos', 'consumos_usd', 'ajustes_usd', 'total_usd', 'tasa_acordada', 'tasa_referencia',
        'total_bs', 'aviso_restaurante', 'estado', 'archivo', 'huella', 'cerrado_por', 'cerrado_en', 'revertido_por', 'revertido_en', 'motivo_reverso',
    ];

    protected $casts = [
        'desde' => 'date',
        'hasta' => 'date',
        'desayunos' => 'integer',
        'consumos_usd' => 'decimal:2',
        'ajustes_usd' => 'decimal:2',
        'total_usd' => 'decimal:2',
        'tasa_acordada' => 'decimal:8',
        'tasa_referencia' => 'decimal:8',
        'total_bs' => 'decimal:2',
        'aviso_restaurante' => 'boolean',
        'cerrado_en' => 'datetime',
        'revertido_en' => 'datetime',
    ];

    public function scopeVigentes(Builder $q): Builder
    {
        return $q->where('estado', self::VIGENTE);
    }

    /** Cierres vigentes de ese restaurante que tocan el rango. */
    public static function scopeQueTocan(Builder $q, int $restauranteId, string $desde, string $hasta): Builder
    {
        return $q->vigentes()->where('restaurante_id', $restauranteId)->whereDate('desde', '<=', $hasta)->whereDate('hasta', '>=', $desde);
    }

    /** Si ese día está pagado para ese restaurante (R36). */
    public static function diaPagado(int $restauranteId, string $dia): bool
    {
        return static::query()->queTocan($restauranteId, $dia, $dia)->exists();
    }

    public function vigente(): bool
    {
        return $this->estado === self::VIGENTE;
    }

    public function dias(): string
    {
        return $this->desde->equalTo($this->hasta)
            ? $this->desde->format('d/m/Y')
            : 'del '.$this->desde->format('d/m/Y').' al '.$this->hasta->format('d/m/Y');
    }

    /** El PDF guardado sigue igual al generado. */
    public function integro(): bool
    {
        $disco = Storage::disk('local');

        return $this->archivo !== null && $this->huella !== null && $disco->exists($this->archivo)
            && hash_equals($this->huella, hash('sha256', $disco->get($this->archivo)));
    }

    public function nombreArchivo(): string
    {
        return 'cierre-'.$this->id.'-'.Str::slug($this->restaurante?->nombre ?? 'restaurante').'-'.$this->desde->format('Ymd').'.pdf';
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }

    public function cerrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }

    public function revertidor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revertido_por');
    }

    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }

    public function ajustes(): HasMany
    {
        return $this->hasMany(Ajuste::class);
    }
}
