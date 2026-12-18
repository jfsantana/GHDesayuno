<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Soporte (solo jsantana): no cuenta como rol del hotel y el hotel no lo ve. */
    public const ADMIN_ALL = 'admin_all';

    public const ADMIN_HOTEL = 'admin_hotel';

    /** Cierre de pago, tasa acordada y ajustes de cuadre (V0.1 §2.9). */
    public const ADMIN_FINANCIERO = 'admin_financiero';

    public const GERENTE_HOTEL = 'gerente_hotel';

    public const RECEPCIONISTA = 'recepcionista';

    public const CAJERO_RESTAURANTE = 'cajero_restaurante';

    public const ADMIN_RESTAURANTE = 'admin_restaurante';

    public const ROLES = [
        self::ADMIN_ALL, self::ADMIN_HOTEL, self::ADMIN_FINANCIERO, self::GERENTE_HOTEL,
        self::RECEPCIONISTA, self::CAJERO_RESTAURANTE, self::ADMIN_RESTAURANTE,
    ];

    /** Roles del lado del restaurante: son los únicos que tienen restaurante_id. */
    public const ROLES_RESTAURANTE = [self::CAJERO_RESTAURANTE, self::ADMIN_RESTAURANTE];

    protected $fillable = ['name', 'usuario', 'email', 'password', 'rol', 'restaurante_id', 'activo'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'restaurante_id' => 'integer',
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'activo' => 'boolean',
    ];

    /** Nombre de la ruta principal de cada rol (SPEC §1). */
    public function rutaInicio(): string
    {
        return match ($this->rol) {
            self::ADMIN_ALL, self::ADMIN_HOTEL => 'admin.panel',
            self::ADMIN_FINANCIERO => 'financiero.indicadores',
            self::GERENTE_HOTEL => 'gerente.indicadores',
            self::RECEPCIONISTA => 'recepcion.tarjetas.index',
            self::CAJERO_RESTAURANTE => 'caja.escaner',
            self::ADMIN_RESTAURANTE => 'restaurante.tablero',
        };
    }

    /** Roles que el hotel puede asignar desde la pantalla Usuarios (admin_all no). */
    public static function rolesDelHotel(): array
    {
        return array_values(array_diff(self::ROLES, [self::ADMIN_ALL]));
    }

    /** Usuarios que ve y administra el hotel: nunca el de soporte. */
    public function scopeDelHotel(Builder $query): Builder
    {
        return $query->where('rol', '!=', self::ADMIN_ALL);
    }

    /** Cierra sus sesiones abiertas y anula "mantener mi sesión abierta". */
    public function cerrarSesiones(): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $this->id)->delete();
        }
    }

    public function etiquetaRol(): string
    {
        return match ($this->rol) {
            self::ADMIN_ALL => 'Soporte',
            self::ADMIN_HOTEL => 'Administrador del hotel',
            self::ADMIN_FINANCIERO => 'Administrador financiero',
            self::GERENTE_HOTEL => 'Gerente del hotel',
            self::RECEPCIONISTA => 'Recepcionista',
            self::CAJERO_RESTAURANTE => 'Cajero de restaurante',
            self::ADMIN_RESTAURANTE => 'Administrativo de restaurante',
        };
    }

    public function esDeRestaurante(): bool
    {
        return in_array($this->rol, self::ROLES_RESTAURANTE, true);
    }

    /** Debe estar activo y, si es de restaurante, su restaurante también. */
    public function puedeIngresar(): bool
    {
        return $this->activo && (! $this->esDeRestaurante() || (bool) $this->restaurante?->activo);
    }

    public function restaurante(): BelongsTo
    {
        return $this->belongsTo(Restaurante::class);
    }
}
