<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categoria extends Model
{
    /** Punto de partida que se ofrece a una empresa que aún no tiene categorías. */
    public const SUGERIDAS = ['Comidas', 'Bebidas', 'Dulces', 'Artículos religiosos', 'Artículos navideños'];

    protected $fillable = [
        'empresa_id',
        'nombre',
        'orden',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'orden' => 'integer',
    ];

    /** Orden en que se muestran en el panel y en la caja. */
    public function scopeEnOrden(Builder $consulta): Builder
    {
        return $consulta->orderBy('orden')->orderBy('nombre');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }
}
