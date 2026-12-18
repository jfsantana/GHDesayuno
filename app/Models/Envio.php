<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Envio extends Model
{
    public const CORREO = 'CORREO';

    public const WHATSAPP = 'WHATSAPP';

    public const CANALES = [self::CORREO, self::WHATSAPP];

    public const ENVIO = 'ENVIO';

    public const REENVIO = 'REENVIO';

    public const PENDIENTE = 'PENDIENTE';

    public const ENVIADO = 'ENVIADO';

    public const FALLIDO = 'FALLIDO';

    /** El destino real va cifrado y nunca se muestra ni se serializa (CLAUDE.md regla 13c). */
    protected $hidden = ['destino_cifrado'];

    protected $fillable = [
        'tarjeta_id', 'canal', 'destino_enmascarado', 'destino_cifrado', 'nombre_destino', 'tipo', 'estado', 'intentos', 'proximo_intento_en', 'ultimo_error', 'enviado_en', 'solicitado_por',
    ];

    protected $casts = [
        'destino_cifrado' => 'encrypted',
        'intentos' => 'integer',
        'proximo_intento_en' => 'datetime',
        'enviado_en' => 'datetime',
    ];

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }

    public function nombreEstado(): string
    {
        return [self::PENDIENTE => 'Pendiente', self::ENVIADO => 'Enviado', self::FALLIDO => 'Fallido'][$this->estado] ?? $this->estado;
    }

    /** Reenvío que hizo el sistema solo porque cambiaron los desayunos (V0.1 R9). */
    public function esActualizacion(): bool
    {
        return $this->tipo === self::REENVIO && $this->solicitado_por === null;
    }

    public function tarjeta(): BelongsTo
    {
        return $this->belongsTo(Tarjeta::class);
    }
}
