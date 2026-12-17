<?php

namespace App\Support\Icg;

use Carbon\CarbonImmutable;

/** Cargo de desayuno adicional a una habitación (fila tipo A de HRESERVASCARGOS). */
final class AdicionalIcg
{
    public function __construct(
        public readonly int $linea,
        public readonly CarbonImmutable $fecha,
        public readonly string $articulo,
        public readonly ?string $descripcion,
        public readonly float $unidades,
    ) {}
}
