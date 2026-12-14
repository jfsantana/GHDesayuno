<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Evento extends Model
{
    /** Error que deben devolver caja y puestos ante una tarjeta de un evento vencido. */
    public const MENSAJE_VENCIDO = 'Esta tarjeta pertenece a un evento vencido y ya no es válida.';

    protected $fillable = [
        'empresa_id',
        'nombre',
        'fecha_evento',
        'fecha_vencimiento',
        'tasa_cambio',
        'activo',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'fecha_evento' => 'date',
        'fecha_vencimiento' => 'datetime',
        'tasa_cambio' => 'decimal:2',
        'activo' => 'boolean',
    ];

    /** Sin fecha de vencimiento, el evento no caduca. */
    public function estaVencido(): bool
    {
        return $this->fecha_vencimiento !== null && now()->greaterThan($this->fecha_vencimiento);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function puestos(): HasMany
    {
        return $this->hasMany(Puesto::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public function tarjetas(): HasMany
    {
        return $this->hasMany(Tarjeta::class);
    }

    public function ventaItems(): HasManyThrough
    {
        return $this->hasManyThrough(VentaItem::class, Tarjeta::class, 'evento_id', 'tarjeta_codigo', 'id', 'codigo');
    }

    public function pagos(): HasManyThrough
    {
        return $this->hasManyThrough(Pago::class, Tarjeta::class, 'evento_id', 'tarjeta_codigo', 'id', 'codigo');
    }
}
