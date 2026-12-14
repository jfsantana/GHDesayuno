<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Empresa extends Model
{
    protected $fillable = [
        'nombre',
        'slug',
        'logo_url',
        'color_primario',
        'color_secundario',
        'mensaje_ticket',
        'activo',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function eventos(): HasMany
    {
        return $this->hasMany(Evento::class);
    }

    public function eventoActivo(): HasOne
    {
        return $this->hasOne(Evento::class)->where('activo', true)->latest('fecha_evento');
    }

    public function categorias(): HasMany
    {
        return $this->hasMany(Categoria::class);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function puestos(): HasManyThrough
    {
        return $this->hasManyThrough(Puesto::class, Evento::class);
    }

    public function productos(): HasManyThrough
    {
        return $this->hasManyThrough(Producto::class, Evento::class);
    }

    public function tarjetas(): HasManyThrough
    {
        return $this->hasManyThrough(Tarjeta::class, Evento::class);
    }
}
