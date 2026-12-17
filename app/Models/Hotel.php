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
        'correo_financiero', 'correos_aviso_semanal', 'articulos_desayuno', 'bebes_desayunan', 'carta_blanca_campos', 'carta_blanca_limite',
    ];

    protected $casts = ['bebes_desayunan' => 'boolean', 'icg_revisado_hasta' => 'datetime'];

    /** Separa una lista escrita con comas, sin espacios ni vacíos. */
    public static function lista(?string $texto): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $texto)), fn ($v) => $v !== ''));
    }

    /** Destinatarios del aviso semanal (V0.1 R33): gerente, financiero y los adicionales, sin repetir. */
    public function destinatariosAvisoSemanal(): array
    {
        $correos = array_merge([$this->correo_gerente, $this->correo_financiero], self::lista($this->correos_aviso_semanal));

        return array_values(array_unique(array_filter(array_map(fn ($c) => mb_strtolower(trim((string) $c)), $correos))));
    }

    /** Códigos de artículo del ICG que cuentan como desayuno adicional (V0.1 R3). */
    public function articulosDesayuno(): array
    {
        return self::lista($this->articulos_desayuno);
    }

    /** Campos libres de la reserva que marcan carta blanca, campo => valor (V0.1 R22). */
    public function camposCartaBlanca(): array
    {
        return collect(self::lista($this->carta_blanca_campos))
            ->mapWithKeys(fn ($par) => [mb_strtoupper(trim(strtok($par, '='))) => trim(substr($par, strpos($par, '=') + 1))])->all();
    }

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
