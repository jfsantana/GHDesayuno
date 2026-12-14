<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Soporte (solo jsantana): no cuenta como rol del hotel y el hotel no lo ve. */
    public const ADMIN_ALL = 'admin_all';

    public const ADMIN_HOTEL = 'admin_hotel';

    public const GERENTE_HOTEL = 'gerente_hotel';

    public const RECEPCIONISTA = 'recepcionista';

    public const CAJERO_RESTAURANTE = 'cajero_restaurante';

    public const ADMIN_RESTAURANTE = 'admin_restaurante';

    public const ROLES = [
        self::ADMIN_ALL, self::ADMIN_HOTEL, self::GERENTE_HOTEL,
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

    /** Nombre de la ruta principal de cada rol. Las pantallas de cada rol llegan en las fases 1.2 y siguientes. */
    public function rutaInicio(): string
    {
        return 'inicio.panel';
    }

    public function etiquetaRol(): string
    {
        return match ($this->rol) {
            self::ADMIN_ALL => 'Soporte',
            self::ADMIN_HOTEL => 'Administrador del hotel',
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
