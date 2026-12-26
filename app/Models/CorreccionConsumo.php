<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Corrección de una entrega por el administrativo del restaurante (Fase 4.8): anularla o cambiarla de comida. */
class CorreccionConsumo extends Model
{
    public const ANULAR = 'ANULAR';

    public const CAMBIAR = 'CAMBIAR';

    protected $table = 'correcciones_consumo';

    protected $fillable = [
        'consumo_id', 'restaurante_id', 'accion', 'producto_antes_id', 'producto_despues_id',
        'costo_antes_usd', 'costo_despues_usd', 'motivo', 'usuario_id',
    ];

    protected $casts = ['costo_antes_usd' => 'decimal:2', 'costo_despues_usd' => 'decimal:2'];

    public function consumo(): BelongsTo
    {
        return $this->belongsTo(Consumo::class);
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }

    public function productoAntes(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_antes_id');
    }

    public function productoDespues(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_despues_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
