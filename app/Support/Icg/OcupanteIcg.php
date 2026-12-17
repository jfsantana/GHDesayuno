<?php

namespace App\Support\Icg;

/** Ocupante de una habitación (HOCUPANTESRESERVA). Tiene datos personales: no se guarda ni se audita completo. */
final class OcupanteIcg
{
    public function __construct(
        public readonly int $linea,
        public readonly int $orden,
        public readonly ?string $nombre,
        public readonly bool $adulto,
        public readonly ?string $telefono,
        public readonly ?string $correo,
    ) {}
}
