<?php

namespace App\Support\Tarjetas;

use App\Models\Consumo;
use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Support\Icg\ReservaIcg;
use Carbon\CarbonImmutable;

/**
 * Lo que muestra la tarjeta en un día: desayunos que tocan hoy, entregados y pendientes,
 * y los de la estadía (pendientes calculados al momento, sin guardar estimados: DECISIONES §2.17).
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
        public readonly bool $deFoto,
        public readonly bool $hoyCerrado = false,
    ) {}

    public static function de(Tarjeta $tarjeta, ?ReservaIcg $reserva, CarbonImmutable $dia, bool $deFoto = false): self
    {
        $cierre = Hotel::actual()?->desayuno_cierre ?? '10:30';
        $consumos = Consumo::query()->whereIn('tarjeta_linea_id', $tarjeta->lineas()->pluck('id'))->where('estado_aprobacion', '!=', Consumo::RECHAZADO);
        $entregadosEstadia = (clone $consumos)->count();
        $entregadosHoy = (clone $consumos)->whereDate('entregado_en', $dia->toDateString())->count();

        if ($reserva === null || ! $tarjeta->estaActiva()) {
            return new self(0, $entregadosHoy, 0, $entregadosEstadia, 0, 0, $deFoto);
        }

        $hoy = $reserva->desayunosDelDia($dia, $cierre);
        // Pasada la hora de cierre, lo de hoy ya no se puede retirar: se pierde (DECISIONES §2.16).
        $hoyCerrado = $dia->isSameDay(now()) && now()->format('H:i') > $cierre;

        return new self(
            hoy: $hoy,
            entregadosHoy: $entregadosHoy,
            pendientesHoy: $hoyCerrado ? 0 : max(0, $hoy - $entregadosHoy),
            entregadosEstadia: $entregadosEstadia,
            pendientesEstadia: $reserva->pendientesEstadia($dia, $cierre, $entregadosHoy, $hoyCerrado),
            porDia: $reserva->personasConDerecho($dia),
            deFoto: $deFoto,
            hoyCerrado: $hoyCerrado,
        );
    }
}
