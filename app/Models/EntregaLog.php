<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntregaLog extends Model
{
    protected $table = 'entregas_log';

    protected $fillable = [
        'venta_item_id',
        'usuario_id',
        'cantidad_entregada',
        'operacion',
    ];

    protected $casts = [
        'venta_item_id' => 'integer',
        'usuario_id' => 'integer',
        'cantidad_entregada' => 'integer',
    ];

    public function ventaItem(): BelongsTo
    {
        return $this->belongsTo(VentaItem::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
