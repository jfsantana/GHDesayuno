<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Tipo de comida del hotel (Fase 4.8): desayuno, almuerzo, cena y los que cree el hotel, cada uno con su horario
 * (el mismo todos los días, inicio y cierre incluidos). "regimen" es la marca del régimen del ICG que lo da
 * (ARTICULOSREGIMENES.DESAYUNO, ALMUERZO o CENA); un tipo sin marca solo llega por artículos de consumo.
 * Inactivo: no se vende ni se entrega.
 */
class TipoComida extends Model
{
    public const REGIMENES = ['DESAYUNO', 'ALMUERZO', 'CENA'];

    protected $table = 'tipos_comida';

    protected $fillable = ['hotel_id', 'codigo', 'nombre', 'singular', 'plural', 'femenino', 'letra', 'inicio', 'cierre', 'regimen', 'orden', 'activo'];

    protected $casts = ['femenino' => 'boolean', 'activo' => 'boolean', 'orden' => 'integer'];

    protected static function booted(): void
    {
        static::saved(fn () => self::olvidar());
        static::deleted(fn () => self::olvidar());
    }

    /** Los tres de siempre, para un hotel nuevo: solo el desayuno activo. */
    public static function crearBase(Hotel $hotel): void
    {
        $base = [
            ['DESAYUNO', 'Desayuno', 'desayuno', 'desayunos', false, 'D', '06:30', '10:30', 1, true],
            ['ALMUERZO', 'Almuerzo', 'almuerzo', 'almuerzos', false, 'A', '12:00', '15:00', 2, false],
            ['CENA', 'Cena', 'cena', 'cenas', true, 'C', '19:00', '22:00', 3, false],
        ];

        foreach ($base as [$codigo, $nombre, $singular, $plural, $femenino, $letra, $inicio, $cierre, $orden, $activo]) {
            static::firstOrCreate(['hotel_id' => $hotel->id, 'codigo' => $codigo], compact('nombre', 'singular', 'plural', 'femenino', 'letra', 'inicio', 'cierre', 'orden', 'activo') + ['regimen' => $codigo]);
        }
    }

    /** Los tipos del hotel, en el orden del día (guardados mientras dura la petición). */
    public static function todos(): Collection
    {
        $cache = self::cache();

        return $cache['todos'] ??= static::query()->where('hotel_id', Hotel::actual()?->id)->orderBy('orden')->orderBy('id')->get()->keyBy('codigo');
    }

    public static function olvidar(): void
    {
        unset(self::cache()['todos']);
    }

    private static function cache(): \ArrayObject
    {
        if (! app()->bound('tipos_comida.cache')) {
            app()->instance('tipos_comida.cache', new \ArrayObject);
        }

        return app('tipos_comida.cache');
    }

    public static function de(string $codigo): ?self
    {
        return self::todos()->get($codigo);
    }

    /** @return list<string> Los códigos, en el orden del día; solo los activos si se pide. */
    public static function codigos(bool $soloActivos = false): array
    {
        return self::todos()->when($soloActivos, fn ($c) => $c->where('activo', true))->keys()->all();
    }

    /** El tipo que da esa marca del régimen del ICG (DESAYUNO, ALMUERZO o CENA), si el hotel lo tiene. */
    public static function delRegimen(string $marca): ?self
    {
        return self::todos()->firstWhere('regimen', $marca);
    }

    /**
     * Los códigos de tipo que ya tienen algún registro: comidas (de cualquier versión, activas o no), derechos
     * de desayuno por habitación o entregas de contingencia. Un tipo con registros no se borra, solo se desactiva.
     *
     * @return list<string>
     */
    public static function codigosEnUso(): array
    {
        return Producto::query()->where('hotel_id', Hotel::actual()?->id)->distinct()->pluck('tipo')
            ->merge(Derecho::query()->distinct()->pluck('tipo'))
            ->merge(Contingencia::query()->distinct()->pluck('tipo'))
            ->unique()->values()->all();
    }

    /** ¿Algún registro usa este tipo? */
    public function enUso(): bool
    {
        return Producto::query()->where('hotel_id', $this->hotel_id)->where('tipo', $this->codigo)->exists()
            || Derecho::query()->where('tipo', $this->codigo)->exists()
            || Contingencia::query()->where('tipo', $this->codigo)->exists();
    }

    /** El desayuno es la comida que ofrece el hotel y la que el sistema da por supuesta: no se borra. */
    public function esBase(): bool
    {
        return $this->codigo === Producto::DESAYUNO;
    }

    /** HH:MM, aunque la base lo guarde con segundos. */
    protected function inicio(): Attribute
    {
        return Attribute::get(fn (?string $valor) => $valor === null ? null : substr($valor, 0, 5));
    }

    protected function cierre(): Attribute
    {
        return Attribute::get(fn (?string $valor) => $valor === null ? null : substr($valor, 0, 5));
    }

    public function abierto(CarbonInterface $momento): bool
    {
        $hora = $momento->format('H:i');

        return $this->activo && $hora >= $this->inicio && $hora <= $this->cierre;
    }

    /** "de 06:30 a 10:30". */
    public function textoHorario(): string
    {
        return "de {$this->inicio} a {$this->cierre}";
    }

    /** "del desayuno", "de la cena". */
    public function del(): string
    {
        return ($this->femenino ? 'de la ' : 'del ').$this->singular;
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
