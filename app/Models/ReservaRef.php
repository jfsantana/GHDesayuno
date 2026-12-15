<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Foto de la reserva leída del ICG. Sin teléfono ni correo: se leen del ICG cuando hacen falta. */
class ReservaRef extends Model
{
    protected $table = 'reservas_ref';

    protected $fillable = [
        'num_reserva', 'check_in', 'check_out', 'estado_icg', 'nombre_titular',
        'leida_en', 'revisada_en', 'alerta_cancelacion_en',
    ];

    protected $casts = [
        'check_in' => 'date',
        'check_out' => 'date',
        'estado_icg' => 'integer',
        'leida_en' => 'datetime',
        'revisada_en' => 'datetime',
        'alerta_cancelacion_en' => 'datetime',
    ];

    public function tarjetas(): HasMany
    {
        return $this->hasMany(Tarjeta::class);
    }
}
