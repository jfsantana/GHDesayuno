<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Corte mensual AAAA-MM. Siempre el del mes en curso según el servidor (America/Caracas);
 * nunca se recibe de un request (CLAUDE.md §6 regla 4).
 */
class Periodo extends Model
{
    public const ABIERTO = 'ABIERTO';

    public const CERRADO = 'CERRADO';

    protected $fillable = ['hotel_id', 'anio', 'mes', 'codigo', 'estado', 'cerrado_en'];

    protected $casts = [
        'anio' => 'integer',
        'mes' => 'integer',
        'cerrado_en' => 'datetime',
    ];

    /** Periodo del mes en curso; lo crea si no existe. */
    public static function actual(Hotel $hotel, ?Carbon $momento = null): self
    {
        return static::delMes($hotel, ($momento ?? now())->copy()->timezone(config('app.timezone')));
    }

    /** Periodo del mes de una fecha dada; lo crea si no existe. */
    public static function delMes(Hotel $hotel, Carbon $fecha): self
    {
        $clave = ['hotel_id' => $hotel->id, 'anio' => $fecha->year, 'mes' => $fecha->month];

        try {
            return static::firstOrCreate($clave, ['codigo' => $fecha->format('Y-m'), 'estado' => self::ABIERTO]);
        } catch (UniqueConstraintViolationException) {
            // Otro proceso lo creó al mismo tiempo.
            return static::where($clave)->firstOrFail();
        }
    }

    public function estaCerrado(): bool
    {
        return $this->estado === self::CERRADO;
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }

    public function ajustes(): HasMany
    {
        return $this->hasMany(Ajuste::class);
    }

    public function cortes(): HasMany
    {
        return $this->hasMany(CorteReporte::class);
    }
}
