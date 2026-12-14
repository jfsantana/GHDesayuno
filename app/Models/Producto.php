<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    protected $fillable = [
        'evento_id',
        'puesto_id',
        'categoria_id',
        'nombre',
        'precio',
        'activo',
    ];

    protected $casts = [
        'evento_id' => 'integer',
        'puesto_id' => 'integer',
        'categoria_id' => 'integer',
        'precio' => 'decimal:2',
        'activo' => 'boolean',
    ];

    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function ventaItems(): HasMany
    {
        return $this->hasMany(VentaItem::class);
    }
}
