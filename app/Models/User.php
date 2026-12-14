<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'empresa_id',
        'name',
        'usuario',
        'email',
        'password',
        'rol',
        'puesto_id',
        'activo',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'puesto_id' => 'integer',
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'activo' => 'boolean',
    ];

    /** Nombre de la ruta principal de cada rol. */
    public function rutaInicio(): string
    {
        return match ($this->rol) {
            'superadmin', 'admin' => 'admin.dashboard',
            'caja' => 'caja.index',
            'puesto' => 'puesto.index',
        };
    }

    public function etiquetaRol(): string
    {
        return match ($this->rol) {
            'superadmin' => 'Superadministrador',
            'admin' => 'Administrador',
            'caja' => 'Caja',
            'puesto' => 'Puesto',
        };
    }

    /**
     * El usuario debe estar activo y, salvo el superadmin,
     * pertenecer a una empresa activa.
     */
    public function puedeIngresar(): bool
    {
        return $this->activo && ($this->rol === 'superadmin' || (bool) $this->empresa?->activo);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }

    public function tarjetasActivadas(): HasMany
    {
        return $this->hasMany(Tarjeta::class, 'activado_por');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'usuario_id');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(EntregaLog::class, 'usuario_id');
    }
}
