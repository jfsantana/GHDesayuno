<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Corrección del contacto del pagador. Los valores quedan enmascarados. */
class ContactoCambio extends Model
{
    public const TELEFONO = 'TELEFONO';

    public const CORREO = 'CORREO';

    protected $fillable = [
        'id_pagador_icg', 'campo', 'valor_antes_enmascarado', 'valor_despues_enmascarado', 'usuario_id', 'escrito_en_icg',
    ];

    protected $casts = ['escrito_en_icg' => 'boolean'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
