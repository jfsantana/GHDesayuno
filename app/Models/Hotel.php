<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * La instalación (una fila por hotel). Sin claves ni tokens: van en .env (CLAUDE.md §6 regla 15).
 */
class Hotel extends Model
{
    protected $table = 'hoteles';

    protected $fillable = [
        'codigo', 'nombre', 'ciudad', 'logo', 'correo_remitente', 'nombre_remitente',
        'whatsapp_numero', 'whatsapp_plantilla', 'mensaje_huesped', 'correo_alertas', 'correo_gerente',
        'correo_financiero', 'correos_aviso_semanal', 'bebes_desayunan', 'carta_blanca_campos', 'carta_blanca_limite',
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

    /** Un hotel nuevo nace con sus tipos de comida (Fase 4.8). */
    protected static function booted(): void
    {
        static::created(fn (self $hotel) => TipoComida::crearBase($hotel));
    }

    /** El desayuno se entrega desde la hora de inicio hasta la de cierre, ambas incluidas. */
    public function desayunoAbierto(CarbonInterface $momento): bool
    {
        return $this->abierto(Producto::DESAYUNO, $momento);
    }

    public function horarioDesayuno(): string
    {
        return $this->textoHorario(Producto::DESAYUNO) ?? '';
    }

    /**
     * Horario de un tipo de comida (Fase 4.8: está en Administración → Tipos de comida). Null si el tipo no
     * existe o está inactivo.
     *
     * @return array{0: string, 1: string}|null
     */
    public function horario(string $tipo): ?array
    {
        $t = TipoComida::de($tipo);

        return $t && $t->activo ? [$t->inicio, $t->cierre] : null;
    }

    /** La comida de ese tipo se entrega desde la hora de inicio hasta la de cierre, ambas incluidas. */
    public function abierto(string $tipo, CarbonInterface $momento): bool
    {
        return (bool) TipoComida::de($tipo)?->abierto($momento);
    }

    /** "de 06:30 a 10:30", o null si el tipo no existe o está inactivo. */
    public function textoHorario(string $tipo): ?string
    {
        $horario = $this->horario($tipo);

        return $horario ? "de {$horario[0]} a {$horario[1]}" : null;
    }

    /** @return list<string> Los tipos activos, en el orden del día. */
    public function tiposConHorario(): array
    {
        return TipoComida::codigos(soloActivos: true);
    }

    /** La hora de cierre de ese tipo (aunque esté inactivo, para vencer lo que quedó); sin él, la del desayuno. */
    public function cierreDe(string $tipo): string
    {
        return TipoComida::de($tipo)?->cierre ?? TipoComida::de(Producto::DESAYUNO)?->cierre ?? '10:30';
    }

    /** El último cierre del día (para vencer los tickets el día de salida). */
    public function ultimoCierre(): string
    {
        return max(array_map(fn (string $t) => $this->cierreDe($t), $this->tiposConHorario() ?: [Producto::DESAYUNO]));
    }

    public function tiposComida(): HasMany
    {
        return $this->hasMany(TipoComida::class);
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
