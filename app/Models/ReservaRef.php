<?php

namespace App\Models;

use App\Support\Icg\LineaReservaIcg;
use App\Support\Icg\ReservaIcg;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Foto de la reserva leída del ICG. Sin teléfono ni correo: se leen del ICG cuando hacen falta. */
class ReservaRef extends Model
{
    protected $table = 'reservas_ref';

    protected $fillable = [
        'num_reserva', 'check_in', 'check_out', 'estado_icg', 'nombre_titular', 'habitaciones',
        'leida_en', 'revisada_en', 'alerta_cancelacion_en',
        'derechos_leidos_en', 'pendiente_icg', 'intentos_icg', 'error_icg',
    ];

    protected $casts = [
        'check_in' => 'date',
        'check_out' => 'date',
        'estado_icg' => 'integer',
        'habitaciones' => 'array',
        'leida_en' => 'datetime',
        'revisada_en' => 'datetime',
        'alerta_cancelacion_en' => 'datetime',
        'derechos_leidos_en' => 'datetime',
        'pendiente_icg' => 'boolean',
        'intentos_icg' => 'integer',
    ];

    /** Habitaciones leídas para los desayunos por habitación (V0.1 Fase 4.2). */
    public function habitacionesIcg(): HasMany
    {
        return $this->hasMany(ReservaHabitacion::class)->orderBy('linea');
    }

    /** Guarda (o actualiza) la foto de lo leído del ICG. Nunca teléfono ni correo. */
    public static function fotografiar(ReservaIcg $reserva): self
    {
        return static::updateOrCreate(['num_reserva' => $reserva->numero], [
            'check_in' => $reserva->checkIn, 'check_out' => $reserva->checkOut, 'estado_icg' => $reserva->estado,
            'nombre_titular' => mb_substr((string) $reserva->titular, 0, 150), 'habitaciones' => array_map(fn (LineaReservaIcg $l) => $l->aArreglo(), $reserva->lineas),
            'leida_en' => now(), 'revisada_en' => now(),
        ]);
    }

    /** La reserva tal como estaba en la última lectura (respaldo cuando el ICG no responde). */
    public function comoReservaIcg(): ReservaIcg
    {
        return new ReservaIcg(
            numero: $this->num_reserva,
            checkIn: CarbonImmutable::parse($this->check_in)->startOfDay(),
            checkOut: CarbonImmutable::parse($this->check_out)->startOfDay(),
            estado: $this->estado_icg,
            titular: $this->nombre_titular,
            lineas: array_map(LineaReservaIcg::desdeArreglo(...), $this->habitaciones ?? []),
        );
    }

    public function tarjetas(): HasMany
    {
        return $this->hasMany(Tarjeta::class);
    }
}
