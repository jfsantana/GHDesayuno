<?php

namespace App\Support\Tarjetas;

use App\Models\Hotel;
use App\Models\Producto;
use App\Models\Tarjeta;
use Carbon\CarbonImmutable;

/**
 * Lo que muestra un ticket en un día (V0.1 Fase 4.3): lo que podía retirar hoy, lo entregado y lo que queda,
 * y lo de la estadía. Sale de los derechos de su habitación (CupoHabitacion): ya no se consulta el ICG.
 *
 * Tipos de comida (Fase 4.8): con un tipo, es el estado de ese tipo; sin tipo, la suma de los tipos del ticket.
 * Cada tipo cierra a la hora de cierre de su horario.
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
        public readonly ?string $tipo = null,
    ) {}

    public static function de(Tarjeta $tarjeta, CarbonImmutable $dia, ?string $tipo = null): self
    {
        if ($tipo === null) {
            return self::sumar(array_values(self::porTipo($tarjeta, $dia)));
        }

        $cupo = CupoHabitacion::de($tarjeta, $tipo);
        $entregadosHoy = $cupo->entregados($dia);
        $entregadosEstadia = $cupo->totalEntregado();

        if (! $tarjeta->estaActiva()) {
            return new self(0, $entregadosHoy, 0, $entregadosEstadia, 0, 0, tipo: $tipo);
        }

        $cierre = Hotel::actual()?->cierreDe($tipo) ?? '10:30';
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
            tipo: $tipo,
        );
    }

    /** @return array<string, self> tipo => estado, de los tipos del ticket, en el orden del día. */
    public static function porTipo(Tarjeta $tarjeta, CarbonImmutable $dia): array
    {
        $estados = [];

        foreach (CupoHabitacion::tiposDe($tarjeta) as $tipo) {
            $estados[$tipo] = self::de($tarjeta, $dia, $tipo);
        }

        return $estados;
    }

    /** @param  list<self>  $estados */
    public static function sumar(array $estados): self
    {
        $suma = fn (string $campo) => array_sum(array_map(fn (self $e) => $e->{$campo}, $estados));

        return new self(
            hoy: $suma('hoy'),
            entregadosHoy: $suma('entregadosHoy'),
            pendientesHoy: $suma('pendientesHoy'),
            entregadosEstadia: $suma('entregadosEstadia'),
            pendientesEstadia: $suma('pendientesEstadia'),
            porDia: $suma('porDia'),
            hoyCerrado: $estados !== [] && array_reduce($estados, fn (bool $c, self $e) => $c && $e->hoyCerrado, true),
            adicionalesHoy: $suma('adicionalesHoy'),
            tipo: count($estados) === 1 ? $estados[0]->tipo : null,
        );
    }

    /** "2 desayunos", "1 cena"; sin tipo, "comidas". */
    public function nombre(int $cantidad): string
    {
        return $this->tipo ? Producto::nombreTipo($this->tipo, $cantidad) : $cantidad.' '.($cantidad === 1 ? 'comida' : 'comidas');
    }
}
