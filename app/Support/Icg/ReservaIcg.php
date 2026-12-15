<?php

namespace App\Support\Icg;

use Carbon\CarbonImmutable;

/** Reserva leída del ICG (cabecera). */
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

    public function __construct(
        public readonly string $numero,
        public readonly CarbonImmutable $checkIn,
        public readonly CarbonImmutable $checkOut,
        public readonly int $estado,
        public readonly ?string $titular,
    ) {}

    public function recibeComidas(): bool
    {
        return in_array($this->estado, config('desayunos.icg.estados_con_servicio'), true);
    }

    public function estaAnulada(): bool
    {
        return $this->estado === (int) config('desayunos.icg.estado_anulada');
    }

    public function nombreEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? "Estado {$this->estado}";
    }

    /** Por qué no se le pueden vender comidas; null si sí se puede. */
    public function motivoSinServicio(): ?string
    {
        if ($this->recibeComidas()) {
            return null;
        }

        return match (true) {
            $this->estaAnulada() => 'La reserva está anulada en el ICG.',
            $this->estado === 1 => 'La reserva está sin confirmar en el ICG. Confírmala antes de vender comidas.',
            default => "La reserva está en estado \"{$this->nombreEstado()}\" en el ICG y no recibe comidas.",
        };
    }
}
