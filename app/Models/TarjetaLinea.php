<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Comida vendida en una tarjeta. La base impide consumidos > cantidad (CHECK). */
class TarjetaLinea extends Model
{
    protected $fillable = ['tarjeta_id', 'producto_id', 'cantidad', 'consumidos', 'precio_venta_usd'];

    protected $casts = [
        'cantidad' => 'integer',
        'consumidos' => 'integer',
        'precio_venta_usd' => 'decimal:2',
    ];

    public function disponibles(): int
    {
        return $this->cantidad - $this->consumidos;
    }

    public function tarjeta(): BelongsTo
    {
        return $this->belongsTo(Tarjeta::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }
}
