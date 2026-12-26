<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Línea aceptada de una planilla de contingencia (DECISIONES §2.21). */
class Contingencia extends Model
{
    public const PENDIENTE = 'PENDIENTE';

    public const APROBADO = 'APROBADO';

    public const RECHAZADO = 'RECHAZADO';

    protected $table = 'contingencias';

    protected $fillable = ['tarjeta_id', 'restaurante_id', 'entregado_en', 'cantidad', 'tipo', 'estado', 'cargado_por', 'decidido_por', 'decidido_en'];

    protected $casts = ['entregado_en' => 'datetime', 'decidido_en' => 'datetime', 'cantidad' => 'integer'];

    public function tarjeta(): BelongsTo
    {
        return $this->belongsTo(Tarjeta::class);
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }

    public function cargador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cargado_por');
    }

    public function decisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }

    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }

    public function nombreEstado(): string
    {
        return [self::PENDIENTE => 'Pendiente', self::APROBADO => 'Aprobada', self::RECHAZADO => 'Rechazada'][$this->estado] ?? $this->estado;
    }
}
