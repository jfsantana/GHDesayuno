<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Semana de lunes a domingo, código AAAA-Snn (semana ISO), solo para agrupar y consultar (V0.1 R32).
 * La crea el sistema según la fecha en America/Caracas; nunca se recibe de un request.
 * Las filas con `semana` vacía son los periodos mensuales de V0, que quedan como historia.
 */
class Periodo extends Model
{
    public const ABIERTO = 'ABIERTO';

    public const CERRADO = 'CERRADO';

    protected $fillable = ['hotel_id', 'anio', 'mes', 'semana', 'inicio', 'fin', 'codigo', 'estado', 'cerrado_en'];

    protected $casts = [
        'anio' => 'integer',
        'mes' => 'integer',
        'semana' => 'integer',
        'inicio' => 'date',
        'fin' => 'date',
        'cerrado_en' => 'datetime',
    ];

    /** Semana en curso; la crea si no existe. */
    public static function actual(Hotel $hotel, ?CarbonInterface $momento = null): self
    {
        return static::deLaFecha($hotel, $momento ?? now());
    }

    /** Semana de una fecha dada; la crea si no existe. */
    public static function deLaFecha(Hotel $hotel, CarbonInterface $fecha): self
    {
        $dia = CarbonImmutable::parse($fecha->toDateTimeString(), $fecha->getTimezone())->timezone(config('app.timezone'));
        $clave = ['hotel_id' => $hotel->id, 'anio' => $dia->isoWeekYear(), 'semana' => $dia->isoWeek()];

        try {
            return static::firstOrCreate($clave, [
                'codigo' => self::codigoDe($dia), 'estado' => self::ABIERTO,
                'inicio' => $dia->startOfWeek(CarbonInterface::MONDAY)->toDateString(),
                'fin' => $dia->endOfWeek(CarbonInterface::SUNDAY)->toDateString(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Otro proceso la creó al mismo tiempo.
            return static::where($clave)->firstOrFail();
        }
    }

    public static function codigoDe(CarbonInterface $dia): string
    {
        return sprintf('%d-S%02d', $dia->isoWeekYear(), $dia->isoWeek());
    }

    /** Solo las semanas (no los meses de V0). */
    public function scopeSemanas(Builder $query): Builder
    {
        return $query->whereNotNull('semana');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} desde el lunes 00:00 hasta el domingo 23:59:59 */
    public function rango(): array
    {
        $zona = config('app.timezone');

        return [
            CarbonImmutable::parse($this->inicio->toDateString(), $zona)->startOfDay(),
            CarbonImmutable::parse($this->fin->toDateString(), $zona)->endOfDay(),
        ];
    }

    /** "Del 14/12 al 20/12/2026". */
    public function descripcion(): string
    {
        return 'Del '.$this->inicio->format('d/m').' al '.$this->fin->format('d/m/Y');
    }

    /** La semana anterior a esta (la crea si no existe). */
    public function anterior(): self
    {
        return static::deLaFecha($this->hotel, $this->rango()[0]->subDay());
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
