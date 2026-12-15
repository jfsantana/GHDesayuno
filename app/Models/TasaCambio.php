<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TasaCambio extends Model
{
    public const API = 'API';

    public const USUARIO = 'USUARIO';

    public const ICG = 'ICG';

    protected $table = 'tasas_cambio';

    protected $fillable = ['fecha', 'tasa', 'origen', 'usuario_id'];

    protected $casts = [
        'fecha' => 'date',
        'tasa' => 'decimal:8',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
