<?php

namespace App\Support\Tarjetas;

use App\Models\Consumo;
use App\Models\Derecho;
use App\Models\ReservaHabitacion;
use App\Models\Tarjeta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Cupo de un ticket por habitación (V0.1 R11, Fase 4.3), con los desayunos calculados del ICG (4.2) y lo entregado.
 * - Cada día puede retirar el régimen de ese día más los adicionales que le queden.
 * - Lo entregado en un día descuenta primero el régimen de ese día; lo que pase descuenta adicionales.
 * - El régimen no usado no se acumula; los adicionales no usados sí, hasta la salida.
 * Las entregas rechazadas (contingencia) no cuentan.
 */
final class CupoHabitacion
{
    /** @var array<string, int> día => desayunos del régimen */
    private array $regimen = [];

    /** @var array<string, int> día => adicionales que empiezan a valer ese día */
    private array $adicionales = [];

    /** @var array<string, int> día => entregados */
    private array $entregados;

    private function __construct(public readonly ?ReservaHabitacion $habitacion, Collection $derechos, array $entregados)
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

    public static function de(Tarjeta $tarjeta): self
    {
        $habitacion = $tarjeta->habitacionIcg();
        $entregados = Consumo::query()->whereIn('tarjeta_linea_id', $tarjeta->lineas()->pluck('id'))
            ->where('estado_aprobacion', '!=', Consumo::RECHAZADO)
            ->selectRaw('DATE(entregado_en) AS dia, COUNT(*) AS n')->groupBy('dia')->pluck('n', 'dia')
            ->map(fn ($n) => (int) $n)->all();

        return new self($habitacion, $habitacion?->derechos ?? collect(), $entregados);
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
