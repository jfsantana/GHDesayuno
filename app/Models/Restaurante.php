<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Restaurante extends Model
{
    protected $fillable = ['hotel_id', 'nombre', 'empresa', 'rif', 'email', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function costos(): HasMany
    {
        return $this->hasMany(CostoRestaurante::class);
    }

    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }

    /**
     * Costo vigente que se le paga a este restaurante por una comida:
     * el suyo propio si lo tiene, si no el costo base de la comida.
     */
    public function costoDe(Producto $producto): string
    {
        $propio = $this->costos()
            ->where('producto_codigo', $producto->codigo)
            ->whereNull('cerrado_en')
            ->value('costo_usd');

        return (string) ($propio ?? $producto->costo_base_usd);
    }
}
