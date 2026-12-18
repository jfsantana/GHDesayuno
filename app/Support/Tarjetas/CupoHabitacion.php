<?php

namespace App\Support\Tarjetas;

use App\Models\Consumo;
use App\Models\Derecho;
use App\Models\Producto;
use App\Models\ReservaHabitacion;
use App\Models\Tarjeta;
use App\Models\TarjetaLinea;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Cupo de un ticket por habitación (V0.1 R11, Fase 4.3), con los desayunos calculados del ICG (4.2) y lo entregado.
 * - Cada día puede retirar el régimen de ese día más los adicionales que le queden.
 * - Lo entregado en un día descuenta primero el régimen de ese día; lo que pase descuenta adicionales.
 * - El régimen no usado no se acumula; los adicionales no usados sí, hasta la salida.
 * Las entregas rechazadas (contingencia) no cuentan.
 *
 * Tickets manuales (Fase 4.4): "N por día" se calcula como un régimen de N cada día de la vigencia, y
 * "N en total" como un adicional de N desde el primer día. Una contingencia por conciliar o conciliada
 * comparte lo entregado con el ticket de su habitación, para que no se retire dos veces lo mismo (R29).
 *
 * Tipos de comida (Fase 4.8): el cupo es de un tipo (desayuno, almuerzo o cena). Cada tipo lleva su régimen,
 * sus adicionales y lo entregado de ese tipo. Un ticket manual es del tipo de su comida.
 * Lo anulado por el restaurante (corrección) no cuenta como entregado.
 */
final class CupoHabitacion
{
    /** @var array<string, int> día => desayunos del régimen */
    private array $regimen = [];

    /** @var array<string, int> día => adicionales que empiezan a valer ese día */
    private array $adicionales = [];

    /** @var array<string, int> día => entregados */
    private array $entregados;

    private function __construct(public readonly ?ReservaHabitacion $habitacion, Collection $derechos, array $entregados, public readonly string $tipo = Producto::DESAYUNO)
    {
        foreach ($derechos as $d) {
            if ($d->cantidad <= 0 || ! $d->desde) {
                continue;
            }

            $dia = $d->desde->toDateString();

            if ($d->origen === Derecho::REGIMEN) {
                $this->regimen[$dia] = ($this->regimen[$dia] ?? 0) + $d->cantidad;
            } else {
                $this->adicionales[$dia] = ($this->adicionales[$dia] ?? 0) + $d->cantidad;
            }
        }

        $this->entregados = $entregados;
    }

    public static function de(Tarjeta $tarjeta, string $tipo = Producto::DESAYUNO): self
    {
        $habitacion = $tarjeta->esManual() ? null : $tarjeta->habitacionIcg();
        $derechos = $tarjeta->esManual()
            ? (self::tipoManual($tarjeta) === $tipo ? self::derechosManuales($tarjeta) : collect())
            : ($habitacion?->derechos ?? collect())->filter(fn (Derecho $d) => ($d->tipo ?? Producto::DESAYUNO) === $tipo);

        // Tickets que comparten lo entregado: la habitación y sus contingencias.
        $ids = collect([$tarjeta->id])
            ->merge($tarjeta->tipo === Tarjeta::CONTINGENCIA && $tarjeta->conciliada_con_id ? [$tarjeta->conciliada_con_id] : [])
            ->merge($tarjeta->esManual() ? [] : Tarjeta::where('conciliada_con_id', $tarjeta->id)->pluck('id'));

        $entregados = Consumo::query()->join('productos as p', 'p.id', '=', 'consumos.producto_id')
            ->whereIn('consumos.tarjeta_linea_id', TarjetaLinea::whereIn('tarjeta_id', $ids)->pluck('id'))
            ->whereNotIn('consumos.estado_aprobacion', Consumo::NO_CUENTAN)->where('p.tipo', $tipo)
            ->selectRaw('DATE(consumos.entregado_en) AS dia, COUNT(*) AS n')->groupBy('dia')->pluck('n', 'dia')
            ->map(fn ($n) => (int) $n)->all();

        return new self($habitacion, $derechos, $entregados, $tipo);
    }

    /** El tipo de un ticket manual: el de su comida. */
    public static function tipoManual(Tarjeta $tarjeta): string
    {
        return $tarjeta->lineas()->with('producto')->orderBy('id')->first()?->producto?->tipo ?? Producto::DESAYUNO;
    }

    /**
     * Los tipos de comida que tiene un ticket, en el orden del día: los de sus derechos (o el de su comida, si es
     * manual) y los de lo ya entregado. Sin ninguno, el desayuno.
     *
     * @return list<string>
     */
    public static function tiposDe(Tarjeta $tarjeta): array
    {
        if ($tarjeta->esManual()) {
            return [self::tipoManual($tarjeta)];
        }

        $tipos = ($tarjeta->habitacionIcg()?->derechos ?? collect())->where('cantidad', '>', 0)->pluck('tipo')
            ->merge($tarjeta->lineas()->with('producto')->get()->pluck('producto.tipo'))
            ->filter()->unique()->all();

        $ordenados = array_values(array_intersect(Producto::tipos(), $tipos));

        return $ordenados === [] ? [Producto::DESAYUNO] : $ordenados;
    }

    /** Totales de la estadía sumando todos los tipos: [lo que le tocaba, lo entregado]. */
    public static function totales(Tarjeta $tarjeta): array
    {
        $cupos = array_map(fn (string $t) => self::de($tarjeta, $t), Producto::tipos());

        return [array_sum(array_map(fn (self $c) => $c->totalEstadia(), $cupos)), array_sum(array_map(fn (self $c) => $c->totalEntregado(), $cupos))];
    }

    /** Los desayunos de un ticket manual, con la forma de los derechos de una habitación. */
    private static function derechosManuales(Tarjeta $tarjeta): Collection
    {
        $n = (int) $tarjeta->cantidad;
        $desde = CarbonImmutable::parse($tarjeta->valido_desde->toDateString());
        $hasta = CarbonImmutable::parse($tarjeta->valido_hasta->toDateString());

        if ($n <= 0) {
            return collect();
        }

        if ($tarjeta->modo_cantidad === Tarjeta::TOTAL) {
            return collect([new Derecho(['origen' => Derecho::ADICIONAL, 'cantidad' => $n, 'desde' => $desde, 'hasta' => $hasta])]);
        }

        $dias = collect();

        for ($d = $desde; $d->lte($hasta); $d = $d->addDay()) {
            $dias->push(new Derecho(['origen' => Derecho::REGIMEN, 'cantidad' => $n, 'desde' => $d, 'hasta' => $d]));
        }

        return $dias;
    }

    /** Desayunos del régimen de ese día. */
    public function regimen(CarbonImmutable $dia): int
    {
        return $this->regimen[$dia->toDateString()] ?? 0;
    }

    public function entregados(CarbonImmutable $dia): int
    {
        return $this->entregados[$dia->toDateString()] ?? 0;
    }

    /** Adicionales disponibles al empezar ese día (cargados hasta ese día, menos los usados los días anteriores). */
    public function adicionalesAlEmpezar(CarbonImmutable $dia): int
    {
        $clave = $dia->toDateString();
        $cargados = array_sum(array_filter($this->adicionales, fn ($n, $d) => $d <= $clave, ARRAY_FILTER_USE_BOTH));
        $usados = 0;

        foreach ($this->entregados as $d => $n) {
            if ($d < $clave) {
                $usados += max(0, $n - ($this->regimen[$d] ?? 0));
            }
        }

        return max(0, $cargados - $usados);
    }

    /** Lo que podía retirar ese día en total (régimen + adicionales disponibles). */
    public function tocaban(CarbonImmutable $dia): int
    {
        return $this->regimen($dia) + $this->adicionalesAlEmpezar($dia);
    }

    /** Lo que le queda ese día. */
    public function quedan(CarbonImmutable $dia): int
    {
        return max(0, $this->tocaban($dia) - $this->entregados($dia));
    }

    /** Adicionales que le quedan al terminar ese día. */
    public function adicionalesAlTerminar(CarbonImmutable $dia): int
    {
        return max(0, $this->adicionalesAlEmpezar($dia) - max(0, $this->entregados($dia) - $this->regimen($dia)));
    }

    /** Desayunos del régimen de los días siguientes a ese. */
    public function regimenDespuesDe(CarbonImmutable $dia): int
    {
        $clave = $dia->toDateString();

        return array_sum(array_filter($this->regimen, fn ($n, $d) => $d > $clave, ARRAY_FILTER_USE_BOTH));
    }

    /** Total de la estadía: régimen más adicionales. */
    public function totalEstadia(): int
    {
        return array_sum($this->regimen) + array_sum($this->adicionales);
    }

    /** El régimen más alto de un día (para el mensaje: "desayunos por día"). */
    public function mayorPorDia(): int
    {
        return $this->regimen === [] ? 0 : max($this->regimen);
    }

    public function adicionalesTotales(): int
    {
        return array_sum($this->adicionales);
    }

    public function totalEntregado(): int
    {
        return array_sum($this->entregados);
    }
}
