<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Envio extends Model
{
    public const CORREO = 'CORREO';

    public const WHATSAPP = 'WHATSAPP';

    public const ENVIO = 'ENVIO';

    public const REENVIO = 'REENVIO';

    public const PENDIENTE = 'PENDIENTE';

    public const ENVIADO = 'ENVIADO';

    public const FALLIDO = 'FALLIDO';

    protected $fillable = [
        'tarjeta_id', 'canal', 'destino_enmascarado', 'tipo', 'estado', 'intentos', 'ultimo_error', 'enviado_en', 'solicitado_por',
    ];

    protected $casts = [
        'intentos' => 'integer',
        'enviado_en' => 'datetime',
    ];

    public function tarjeta(): BelongsTo
    {
        return $this->belongsTo(Tarjeta::class);
    }
}
