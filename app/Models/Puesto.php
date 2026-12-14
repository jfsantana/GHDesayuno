<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Puesto extends Model
{
    protected $fillable = [
        'evento_id',
        'nombre',
        'ubicacion',
        'activo',
    ];

    protected $casts = [
        'evento_id' => 'integer',
        'activo' => 'boolean',
    ];

    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function ventaItems(): HasManyThrough
    {
        return $this->hasManyThrough(VentaItem::class, Producto::class);
    }
}
