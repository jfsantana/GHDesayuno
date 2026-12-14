<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * La instalación (una fila por hotel). Sin claves ni tokens: van en .env (CLAUDE.md §6 regla 15).
 */
class Hotel extends Model
{
    protected $table = 'hoteles';

    protected $fillable = [
        'codigo', 'nombre', 'ciudad', 'logo', 'correo_remitente', 'nombre_remitente',
        'whatsapp_numero', 'whatsapp_plantilla', 'mensaje_huesped', 'correo_alertas', 'correo_gerente',
    ];

    /** El hotel de esta instalación. */
    public static function actual(): ?self
    {
        return static::query()->orderBy('id')->first();
    }

    public function periodos(): HasMany
    {
        return $this->hasMany(Periodo::class);
    }

    public function restaurantes(): HasMany
    {
        return $this->hasMany(Restaurante::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }
}
