<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * La instalación (una fila por hotel). Sin claves ni tokens: van en .env (CLAUDE.md §6 regla 15).
 */
class Hotel extends Model
{
    protected $table = 'hoteles';

    protected $fillable = [
        'codigo', 'nombre', 'ciudad', 'desayuno_inicio', 'desayuno_cierre', 'logo', 'correo_remitente', 'nombre_remitente',
        'whatsapp_numero', 'whatsapp_plantilla', 'mensaje_huesped', 'correo_alertas', 'correo_gerente',
    ];

    /** El hotel de esta instalación. */
    public static function actual(): ?self
    {
        return static::query()->orderBy('id')->first();
    }

    /** HH:MM, aunque la base lo guarde con segundos. */
    protected function desayunoInicio(): Attribute
    {
        return Attribute::get(fn (?string $valor) => $valor === null ? null : substr($valor, 0, 5));
    }

    protected function desayunoCierre(): Attribute
    {
        return Attribute::get(fn (?string $valor) => $valor === null ? null : substr($valor, 0, 5));
    }

    /** El desayuno se entrega desde la hora de inicio hasta la de cierre, ambas incluidas. */
    public function desayunoAbierto(CarbonInterface $momento): bool
    {
        $hora = $momento->format('H:i');

        return $hora >= $this->desayuno_inicio && $hora <= $this->desayuno_cierre;
    }

    public function horarioDesayuno(): string
    {
        return "de {$this->desayuno_inicio} a {$this->desayuno_cierre}";
    }

    public function periodos(): HasMany
    {
        return $this->hasMany(Periodo::class);
    }

    public function restaurantes(): HasMany
    {
        return $this->hasMany(Restaurante::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }
}
