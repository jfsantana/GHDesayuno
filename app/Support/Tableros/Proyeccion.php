<?php

namespace App\Support\Tableros;

use App\Models\Derecho;
use App\Models\TipoComida;
use App\Support\Icg\LineaReservaIcg;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Proyección de comidas para el administrativo del restaurante: cuántas comidas, por día y por tipo, tienen derecho
 * los huéspedes del hotel en un rango de fechas. Solo consulta y solo da cantidades: nunca una reserva ni un nombre
 * (regla 7e). Los derechos son del hotel, no de un restaurante: la comida se canjea en cualquiera de ellos.
 * - Régimen: lo de ese día (una fila por noche, vale la mañana siguiente).
 * - Adicionales: lo cargado aparte que sigue vigente ese día; puede retirarse en cualquiera de sus días, por eso no se suma entre días.
 * - En casa o por llegar: según el estado de la habitación hoy en el ICG. En casa = ya hizo check-in (ocupada o con salida);
 *   por llegar = reserva futura o preasignada que todavía no llegó (puede cambiar o no llegar).
 * Por defecto, de hoy a 7 días; como máximo 15 días hacia adelante.
 */
final class Proyeccion
{
    public const DIAS_POR_DEFECTO = 7;

    public const DIAS_MAXIMOS = 15;

    public const POR_PAGINA = 15;

    public function __construct(public readonly CarbonImmutable $desde, public readonly CarbonImmutable $hasta) {}

    /**
     * El rango pedido; si falta o no vale, el de por defecto. Devuelve también los errores para mostrarlos.
     *
     * @return array{0: self, 1: list<string>}
     */
    public static function desdeConsulta(?string $desde, ?string $hasta): array
    {
        $hoy = CarbonImmutable::today();
        $porDefecto = new self($hoy, $hoy->addDays(self::DIAS_POR_DEFECTO));

        if ($desde === null && $hasta === null) {
            return [$porDefecto, []];
        }

        $limite = $hoy->addDays(self::DIAS_MAXIMOS)->toDateString();
        $validador = Validator::make(['desde' => $desde, 'hasta' => $hasta], [
            'desde' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy->toDateString()],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde', 'before_or_equal:'.$limite],
        ], [
            'desde.required' => 'Indica la fecha de inicio.',
            'desde.date_format' => 'La fecha de inicio no es válida.',
            'desde.after_or_equal' => 'La fecha de inicio no puede ser anterior a hoy.',
            'hasta.required' => 'Indica la fecha final.',
            'hasta.date_format' => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la de inicio.',
            'hasta.before_or_equal' => 'La proyección llega como máximo a '.self::DIAS_MAXIMOS.' días desde hoy ('.$hoy->addDays(self::DIAS_MAXIMOS)->format('d/m/Y').').',
        ]);

        if ($validador->fails()) {
            return [$porDefecto, $validador->errors()->all()];
        }

        return [new self(CarbonImmutable::parse($desde), CarbonImmutable::parse($hasta)), []];
    }

    /** Fecha más lejana que se puede pedir. */
    public static function limite(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays(self::DIAS_MAXIMOS);
    }

    /**
     * Una fila por día y tipo de comida activo con algo proyectado.
     *
     * @return Collection<int, object{dia: CarbonImmutable, tipo: string, regimen: int, adicionales: int, regimen_casa: int, regimen_llegar: int, adicionales_casa: int, adicionales_llegar: int}>
     */
    public function filas(): Collection
    {
        $tipos = TipoComida::codigos(soloActivos: true);

        // Derechos agrupados que tocan el rango: pocas filas, aunque haya muchas habitaciones.
        $enCasa = [LineaReservaIcg::OCUPADA, LineaReservaIcg::CHECK_OUT];
        $marcas = implode(',', array_map('intval', $enCasa));

        $grupos = Derecho::query()->join('reserva_habitaciones', 'reserva_habitaciones.id', '=', 'derechos.reserva_habitacion_id')
            ->where('derechos.cantidad', '>', 0)
            ->whereDate('derechos.desde', '<=', $this->hasta)->whereDate('derechos.hasta', '>=', $this->desde)
            ->whereIn(DB::raw("COALESCE(derechos.tipo, 'DESAYUNO')"), $tipos)
            ->selectRaw("derechos.origen, COALESCE(derechos.tipo, 'DESAYUNO') AS tipo, derechos.desde, derechos.hasta, (reserva_habitaciones.estado IN ({$marcas})) AS en_casa, SUM(derechos.cantidad) AS total")
            ->groupBy('derechos.origen', DB::raw("COALESCE(derechos.tipo, 'DESAYUNO')"), 'derechos.desde', 'derechos.hasta', DB::raw("(reserva_habitaciones.estado IN ({$marcas}))"))->get();

        $filas = collect();

        for ($dia = $this->desde; $dia->lte($this->hasta); $dia = $dia->addDay()) {
            foreach ($tipos as $tipo) {
                $vigentes = $grupos->filter(fn ($g) => $g->tipo === $tipo && $g->desde->lte($dia) && $g->hasta->gte($dia));
                $cuenta = fn (string $origen, bool $casa) => (int) $vigentes->where('origen', $origen)->filter(fn ($g) => (bool) $g->en_casa === $casa)->sum('total');
                $regimenCasa = $cuenta(Derecho::REGIMEN, true);
                $regimenLlegar = $cuenta(Derecho::REGIMEN, false);
                $adicionalesCasa = $cuenta(Derecho::ADICIONAL, true);
                $adicionalesLlegar = $cuenta(Derecho::ADICIONAL, false);
                $regimen = $regimenCasa + $regimenLlegar;
                $adicionales = $adicionalesCasa + $adicionalesLlegar;

                if ($regimen + $adicionales > 0) {
                    $filas->push((object) [
                        'dia' => $dia, 'tipo' => $tipo, 'regimen' => $regimen, 'adicionales' => $adicionales,
                        'regimen_casa' => $regimenCasa, 'regimen_llegar' => $regimenLlegar,
                        'adicionales_casa' => $adicionalesCasa, 'adicionales_llegar' => $adicionalesLlegar,
                    ]);
                }
            }
        }

        return $filas;
    }

    /** La proyección paginada (regla del usuario: todo listado lleva paginación). */
    public function paginada(?int $pagina = null): LengthAwarePaginator
    {
        $filas = $this->filas();
        $pagina ??= LengthAwarePaginator::resolveCurrentPage('proyeccion');

        return (new LengthAwarePaginator(
            $filas->forPage($pagina, self::POR_PAGINA)->values(), $filas->count(), self::POR_PAGINA, $pagina,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'proyeccion'],
        ))->withQueryString();
    }

    /** Total del régimen en todo el rango (los adicionales no se suman entre días). */
    public function totalRegimen(): int
    {
        return (int) $this->filas()->sum('regimen');
    }
}
