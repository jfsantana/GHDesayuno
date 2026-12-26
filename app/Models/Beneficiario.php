<?php

namespace App\Models;

use App\Support\Enmascarar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Beneficiario de tickets manuales (V0.1 R25): un trabajador o un externo no alojado.
 * Se reutiliza; nunca se borra, se desactiva. El contacto se guarda cifrado.
 */
class Beneficiario extends Model
{
    public const TRABAJADOR = 'TRABAJADOR';

    public const EXTERNO = 'EXTERNO';

    public const TIPOS = [self::TRABAJADOR => 'Trabajador', self::EXTERNO => 'Externo'];

    protected $fillable = ['nombre', 'tipo', 'documento', 'correo', 'telefono', 'activo', 'creado_por'];

    protected $hidden = ['correo', 'telefono'];

    protected $casts = [
        'correo' => 'encrypted',
        'telefono' => 'encrypted',
        'activo' => 'boolean',
    ];

    /** Tipo de beneficiario que corresponde a cada tipo de ticket: interno para trabajadores, los demás para externos. */
    public static function tipoPara(string $tipoTicket): string
    {
        return $tipoTicket === Tarjeta::INTERNO ? self::TRABAJADOR : self::EXTERNO;
    }

    /** Tipos de beneficiario que una persona puede ver y editar: recepción solo trata con externos; los trabajadores son del gerente. */
    public static function tiposVisibles(User $usuario): array
    {
        return $usuario->rol === User::RECEPCIONISTA ? [self::EXTERNO => self::TIPOS[self::EXTERNO]] : self::TIPOS;
    }

    public function scopeVisiblesPara(Builder $q, User $usuario): Builder
    {
        return $q->whereIn('tipo', array_keys(self::tiposVisibles($usuario)));
    }

    public function scopeActivos(Builder $q): Builder
    {
        return $q->where('activo', true);
    }

    public function correoEnmascarado(): ?string
    {
        return Enmascarar::correo($this->correo);
    }

    public function telefonoEnmascarado(): ?string
    {
        return Enmascarar::telefono($this->telefono);
    }

    public function tarjetas(): HasMany
    {
        return $this->hasMany(Tarjeta::class);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
