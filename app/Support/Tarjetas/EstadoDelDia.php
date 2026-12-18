<?php

namespace App\Support\Tarjetas;

use App\Models\Hotel;
use App\Models\Tarjeta;
use Carbon\CarbonImmutable;

/**
 * Lo que muestra un ticket en un día (V0.1 Fase 4.3): lo que podía retirar hoy, lo entregado y lo que queda,
 * y lo de la estadía. Sale de los desayunos de su habitación (CupoHabitacion): ya no se consulta el ICG.
 */
final class EstadoDelDia
{
    public function __construct(
        public readonly int $hoy,
        public readonly int $entregadosHoy,
        public readonly int $pendientesHoy,
        public readonly int $entregadosEstadia,
        public readonly int $pendientesEstadia,
        public readonly int $porDia,
        public readonly bool $deFoto = false,
        public readonly bool $hoyCerrado = false,
        public readonly int $adicionalesHoy = 0,
    ) {}

    public static function de(Tarjeta $tarjeta, CarbonImmutable $dia): self
    {
        $cupo = CupoHabitacion::de($tarjeta);
        $entregadosHoy = $cupo->entregados($dia);
        $entregadosEstadia = $cupo->totalEntregado();

        if (! $tarjeta->estaActiva()) {
            return new self(0, $entregadosHoy, 0, $entregadosEstadia, 0, 0);
        }

        $cierre = substr((string) (Hotel::actual()?->desayuno_cierre ?? '10:30'), 0, 5);
        // Pasada la hora de cierre, lo de hoy ya no se puede retirar (DECISIONES §2.16); los adicionales siguen.
        $hoyCerrado = $dia->isSameDay(now()) && now()->format('H:i') > $cierre;
        $pendientesHoy = $hoyCerrado ? 0 : $cupo->quedan($dia);

        return new self(
            hoy: $cupo->tocaban($dia),
            entregadosHoy: $entregadosHoy,
            pendientesHoy: $pendientesHoy,
            entregadosEstadia: $entregadosEstadia,
            pendientesEstadia: $cupo->regimenDespuesDe($dia) + ($hoyCerrado ? $cupo->adicionalesAlTerminar($dia) : $pendientesHoy),
            porDia: $cupo->regimen($dia),
            hoyCerrado: $hoyCerrado,
            adicionalesHoy: $cupo->adicionalesAlEmpezar($dia),
        );
    }
}
