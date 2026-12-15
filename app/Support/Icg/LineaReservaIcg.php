<?php

namespace App\Support\Icg;

use Carbon\CarbonImmutable;

/** Habitación (línea de HRESERVAS) de una reserva del ICG. */
final class LineaReservaIcg
{
    /** Nombre de cada estado de línea del ICG (HESTADOSRESERVA). */
    public const ESTADOS = [
        0 => 'Presupuestada',
        1 => 'Sin ocupar',
        2 => 'Preasignada',
        3 => 'Ocupada',
        5 => 'Check out',
        6 => 'Anulada',
        7 => 'No show',
    ];

    public const OCUPADA = 3;

    public const CHECK_OUT = 5;

    public const ANULADA = 6;

    public const NO_SHOW = 7;

    public function __construct(
        public readonly int $linea,
        public readonly int $estado,
        public readonly int $habitacion,
        public readonly ?string $regimen,
        public readonly int $pax,
        public readonly int $ninos,
        public readonly CarbonImmutable $entrada,
        public readonly CarbonImmutable $salida,
        public readonly ?CarbonImmutable $checkinEn = null,
        public readonly ?CarbonImmutable $checkoutEn = null,
    ) {}

    /** Adultos y niños. Los bebés no cuentan (DECISIONES §2.15). */
    public function personas(): int
    {
        return max(0, $this->pax) + max(0, $this->ninos);
    }

    public function incluyeDesayuno(): bool
    {
        return strcasecmp(trim((string) $this->regimen), (string) config('desayunos.icg.regimen_desayuno')) === 0;
    }

    /** El huésped está en la habitación: hizo check-in y tiene número asignado. */
    public function estaOcupada(): bool
    {
        return $this->estado === self::OCUPADA && $this->habitacion > 0;
    }

    public function anuladaONoShow(): bool
    {
        return in_array($this->estado, [self::ANULADA, self::NO_SHOW], true);
    }

    /**
     * Da derecho a desayuno ese día si incluye desayuno y:
     * - está Ocupada, con número, y no pasó su fecha de salida (el día de salida todavía desayuna), o
     * - hizo check-out ESE MISMO día, antes o durante el horario: puede desayunar hasta el cierre
     *   (DECISIONES §2.16 y §2.19). Pasado el cierre ya no queda desayuno de ese día.
     * El horario de entrega lo controla el cajero con Hotel::desayunoAbierto().
     */
    public function daDerecho(CarbonImmutable $dia): bool
    {
        if (! $this->incluyeDesayuno()) {
            return false;
        }

        $dia = $dia->startOfDay();

        if ($this->estaOcupada()) {
            return $dia->lte($this->salida);
        }

        return $this->salioEse($dia);
    }

    /** Hizo check-out ese día (con habitación asignada). */
    public function salioEse(CarbonImmutable $dia): bool
    {
        $fechaSalida = $this->checkoutEn?->startOfDay() ?? $this->salida;

        return $this->estado === self::CHECK_OUT && $this->habitacion > 0 && $dia->startOfDay()->eq($fechaSalida);
    }

    /**
     * Desayunos de esta habitación en un día. El día del check-in solo si fue antes del cierre del desayuno.
     *
     * @param  string  $horaCierre  HH:MM del hotel.
     */
    public function desayunosDelDia(CarbonImmutable $dia, string $horaCierre): int
    {
        if (! $this->daDerecho($dia)) {
            return 0;
        }

        $dia = $dia->startOfDay();
        $desde = $this->checkinEn?->startOfDay() ?? $this->entrada;

        if ($dia->lt($desde)) {
            return 0;
        }

        if ($this->checkinEn && $dia->eq($this->checkinEn->startOfDay()) && $this->checkinEn->format('H:i') >= substr($horaCierre, 0, 5)) {
            return 0;
        }

        return $this->personas();
    }

    /**
     * Desayunos que le tocaban un día ya pasado (contingencia, DECISIONES §2.21): cuenta la
     * habitación si ese día estaba en el hotel, aunque hoy ya haya hecho check-out.
     */
    public function desayunosQueTocaban(CarbonImmutable $dia, string $horaCierre): int
    {
        if (! $this->incluyeDesayuno() || $this->habitacion <= 0 || ! in_array($this->estado, [self::OCUPADA, self::CHECK_OUT], true)) {
            return 0;
        }

        $dia = $dia->startOfDay();
        $desde = $this->checkinEn?->startOfDay() ?? $this->entrada;
        $hasta = $this->estado === self::CHECK_OUT ? ($this->checkoutEn?->startOfDay() ?? $this->salida) : $this->salida;

        if ($dia->lt($desde) || $dia->gt($hasta)) {
            return 0;
        }

        if ($this->checkinEn && $dia->eq($this->checkinEn->startOfDay()) && $this->checkinEn->format('H:i') >= substr($horaCierre, 0, 5)) {
            return 0;
        }

        return $this->personas();
    }

    /** Para la foto en reservas_ref.habitaciones. */
    public function aArreglo(): array
    {
        return [
            'linea' => $this->linea, 'estado' => $this->estado, 'habitacion' => $this->habitacion, 'regimen' => $this->regimen,
            'pax' => $this->pax, 'ninos' => $this->ninos, 'entrada' => $this->entrada->toDateString(), 'salida' => $this->salida->toDateString(),
            'checkin_en' => $this->checkinEn?->format('Y-m-d H:i:s'), 'checkout_en' => $this->checkoutEn?->format('Y-m-d H:i:s'),
        ];
    }

    public static function desdeArreglo(array $d): self
    {
        return new self(
            linea: (int) $d['linea'], estado: (int) $d['estado'], habitacion: (int) $d['habitacion'], regimen: $d['regimen'],
            pax: (int) $d['pax'], ninos: (int) $d['ninos'],
            entrada: CarbonImmutable::parse($d['entrada'])->startOfDay(), salida: CarbonImmutable::parse($d['salida'])->startOfDay(),
            checkinEn: $d['checkin_en'] ? CarbonImmutable::parse($d['checkin_en']) : null,
            checkoutEn: ($d['checkout_en'] ?? null) ? CarbonImmutable::parse($d['checkout_en']) : null,
        );
    }

    public function nombreEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? "Estado {$this->estado}";
    }
}
