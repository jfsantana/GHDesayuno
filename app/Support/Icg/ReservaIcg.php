<?php

namespace App\Support\Icg;

use Carbon\CarbonImmutable;

/**
 * Reserva leída del ICG: cabecera (HRESERVASCAB) y habitaciones (HRESERVAS).
 *
 * Regla del desayuno (DECISIONES §2.15): la reserva es válida si la cabecera no está anulada ni en no show
 * y al menos una habitación está Ocupada (check-in hecho), con número asignado, régimen DI y sin pasar su salida,
 * o hizo check-out ese mismo día (puede desayunar antes de irse).
 */
final class ReservaIcg
{
    /** Nombre de cada estado de la cabecera del ICG (HESTADOSRESERVASCAB). */
    public const ESTADOS = [
        0 => 'Presupuestada',
        1 => 'Sin confirmar',
        3 => 'Confirmada',
        5 => 'Ocupada',
        6 => 'Anulada',
        7 => 'No show',
        9 => 'Sin facturar',
        10 => 'Finalizada',
    ];

    public const ANULADA = 6;

    public const NO_SHOW = 7;

    /**
     * @param  list<LineaReservaIcg>  $lineas
     */
    public function __construct(
        public readonly string $numero,
        public readonly CarbonImmutable $checkIn,
        public readonly CarbonImmutable $checkOut,
        public readonly int $estado,
        public readonly ?string $titular,
        public readonly array $lineas = [],
    ) {}

    /** Habitaciones que dan derecho a desayuno ese día. */
    public function lineasConDerecho(?CarbonImmutable $dia = null): array
    {
        if ($this->cabeceraAnulada()) {
            return [];
        }

        $dia ??= CarbonImmutable::today();

        return array_values(array_filter($this->lineas, fn (LineaReservaIcg $l) => $l->daDerecho($dia)));
    }

    /** Se puede emitir o usar una tarjeta para esta reserva ese día. */
    public function recibeComidas(?CarbonImmutable $dia = null): bool
    {
        return $this->lineasConDerecho($dia) !== [];
    }

    /** Adultos y niños de las habitaciones con derecho. */
    public function personasConDerecho(?CarbonImmutable $dia = null): int
    {
        return array_sum(array_map(fn (LineaReservaIcg $l) => $l->personas(), $this->lineasConDerecho($dia)));
    }

    /** Desayunos que tocan ese día: uno por adulto o niño de cada habitación con derecho. */
    public function desayunosDelDia(CarbonImmutable $dia, string $horaCierre): int
    {
        return array_sum(array_map(fn (LineaReservaIcg $l) => $l->desayunosDelDia($dia, $horaCierre), $this->lineasConDerecho($dia)));
    }

    /** Desayunos que le tocaban un día ya pasado, con las habitaciones que estaban ese día (contingencia). */
    public function desayunosQueTocaban(CarbonImmutable $dia, string $horaCierre): int
    {
        if ($this->cabeceraAnulada()) {
            return 0;
        }

        return array_sum(array_map(fn (LineaReservaIcg $l) => $l->desayunosQueTocaban($dia, $horaCierre), $this->lineas));
    }

    /** Primer y último día de las habitaciones con derecho; null si no hay. */
    public function vigencia(?CarbonImmutable $dia = null): ?array
    {
        $lineas = $this->lineasConDerecho($dia);

        if ($lineas === []) {
            return null;
        }

        $desde = min(array_map(fn (LineaReservaIcg $l) => $l->checkinEn?->startOfDay() ?? $l->entrada, $lineas));
        $hasta = max(array_map(fn (LineaReservaIcg $l) => $l->salida, $lineas));

        return [$desde, $hasta];
    }

    /** Números de habitación con derecho. */
    public function habitaciones(?CarbonImmutable $dia = null): array
    {
        return array_map(fn (LineaReservaIcg $l) => $l->habitacion, $this->lineasConDerecho($dia));
    }

    public function cabeceraAnulada(): bool
    {
        return in_array($this->estado, [self::ANULADA, self::NO_SHOW], true);
    }

    /** Toda la reserva quedó anulada: la cabecera o todas sus habitaciones. Sus tarjetas se anulan. */
    public function estaAnulada(): bool
    {
        if ($this->cabeceraAnulada()) {
            return true;
        }

        return $this->lineas !== [] && self::todas($this->lineas, fn (LineaReservaIcg $l) => $l->anuladaONoShow());
    }

    /**
     * Ninguna habitación sigue en el hotel (estado 5, check-out hecho) y ya no le queda desayuno:
     * o ese día no tiene derecho, o ya pasó el cierre del desayuno ($hoyCerrado). Sus tarjetas
     * terminan ese mismo día, sin esperar al siguiente (DECISIONES §2.19).
     */
    public function terminoEstadia(?CarbonImmutable $dia = null, bool $hoyCerrado = false): bool
    {
        if ($this->estaAnulada() || $this->lineas === [] || ($this->recibeComidas($dia) && ! $hoyCerrado)) {
            return false;
        }

        $sinOcupar = self::todas($this->lineas, fn (LineaReservaIcg $l) => in_array($l->estado, [LineaReservaIcg::CHECK_OUT, LineaReservaIcg::ANULADA, LineaReservaIcg::NO_SHOW], true));

        return $sinOcupar && self::alguna($this->lineas, fn (LineaReservaIcg $l) => $l->estado === LineaReservaIcg::CHECK_OUT);
    }

    private static function todas(array $lineas, callable $condicion): bool
    {
        foreach ($lineas as $linea) {
            if (! $condicion($linea)) {
                return false;
            }
        }

        return true;
    }

    private static function alguna(array $lineas, callable $condicion): bool
    {
        foreach ($lineas as $linea) {
            if ($condicion($linea)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pendientes desde $dia hasta el fin de la vigencia: los de hoy menos los entregados hoy,
     * más los de cada día que falta. Se calcula al momento; no se guarda (DECISIONES §2.17).
     * Si el desayuno de hoy ya cerró, lo de hoy se perdió y no cuenta (no se acumula).
     */
    public function pendientesEstadia(CarbonImmutable $dia, string $horaCierre, int $entregadosHoy, bool $hoyCerrado = false): int
    {
        $vigencia = $this->vigencia($dia);

        if ($vigencia === null) {
            return 0;
        }

        $pendientes = $hoyCerrado ? 0 : max(0, $this->desayunosDelDia($dia, $horaCierre) - $entregadosHoy);

        for ($d = $dia->startOfDay()->addDay(); $d->lte($vigencia[1]); $d = $d->addDay()) {
            $pendientes += $this->desayunosDelDia($d, $horaCierre);
        }

        return $pendientes;
    }

    public function nombreEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? "Estado {$this->estado}";
    }

    /** Por qué no tiene desayuno ese día; null si sí tiene. */
    public function motivoSinServicio(?CarbonImmutable $dia = null): ?string
    {
        if ($this->recibeComidas($dia)) {
            return null;
        }

        $dia ??= CarbonImmutable::today();
        $hay = fn (callable $condicion) => self::alguna($this->lineas, $condicion);

        return match (true) {
            $this->estaAnulada() => 'La reserva está anulada en el ICG.',
            $this->lineas === [] => 'La reserva no tiene habitaciones en el ICG.',
            $hay(fn (LineaReservaIcg $l) => $l->estaOcupada() && ! $l->incluyeDesayuno()) && ! $hay(fn (LineaReservaIcg $l) => $l->estaOcupada() && $l->incluyeDesayuno()) => 'La reserva es solo alojamiento: su régimen no incluye desayuno.',
            $hay(fn (LineaReservaIcg $l) => $l->estaOcupada()) => 'La estadía ya terminó: pasó la fecha de salida.',
            $hay(fn (LineaReservaIcg $l) => $l->salioEse($dia) && ! $l->incluyeDesayuno()) => 'La reserva es solo alojamiento: su régimen no incluye desayuno.',
            $hay(fn (LineaReservaIcg $l) => in_array($l->estado, [0, 1, 2], true)) && ! $hay(fn (LineaReservaIcg $l) => $l->estado === LineaReservaIcg::CHECK_OUT) => 'El huésped todavía no hizo check-in.',
            $this->terminoEstadia($dia) => 'El huésped ya hizo check-out.',
            default => 'Ninguna habitación de la reserva está ocupada con desayuno incluido.',
        };
    }
}
