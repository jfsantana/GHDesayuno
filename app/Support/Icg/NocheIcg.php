<?php

namespace App\Support\Icg;

use Carbon\CarbonImmutable;

/** Una noche de una habitación (fila de HRESERVASLIN), sin datos personales. */
final class NocheIcg
{
    public function __construct(
        public readonly int $linea,
        public readonly CarbonImmutable $fecha,
        public readonly ?string $regimen,
        public readonly bool $conDesayuno,
        public readonly int $adultos,
        public readonly int $ninos,
        public readonly int $bebes,
        // Artículo del régimen (CODREGIMEN): decide la comida de esos desayunos (V0.1 Fase 4.7).
        public readonly ?string $codRegimen = null,
    ) {}
}
