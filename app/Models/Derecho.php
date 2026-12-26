<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Desayunos a los que tiene derecho una habitación (V0.1 R1 a R4).
 * - Régimen: una fila por noche; vale solo la mañana siguiente (desde = hasta). Una noche sin desayuno queda con 0.
 * - Adicional: una fila por cargo; vale desde el día del cargo hasta la salida y no se pierde.
 */
class Derecho extends Model
{
    public const REGIMEN = 'regimen';

    public const ADICIONAL = 'adicional';

    protected $fillable = [
        'reserva_habitacion_id', 'origen', 'tipo', 'noche', 'regimen', 'adultos', 'ninos', 'bebes',
        'cargado_el', 'articulo_icg', 'descripcion', 'producto_id', 'cantidad', 'desde', 'hasta', 'sin_comida',
    ];

    protected $casts = [
        'noche' => 'date',
        'cargado_el' => 'date',
        'desde' => 'date',
        'hasta' => 'date',
        'cantidad' => 'integer',
        'adultos' => 'integer',
        'ninos' => 'integer',
        'bebes' => 'integer',
        'sin_comida' => 'boolean',
    ];

    public function habitacion(): BelongsTo
    {
        return $this->belongsTo(ReservaHabitacion::class, 'reserva_habitacion_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /** Los que valen ese día. */
    public function scopeVigentesEl(Builder $q, CarbonInterface $dia): Builder
    {
        return $q->where('cantidad', '>', 0)->whereDate('desde', '<=', $dia)->whereDate('hasta', '>=', $dia);
    }
}
