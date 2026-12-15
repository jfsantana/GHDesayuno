<?php

namespace App\Support\Icg;

use RuntimeException;

class ReservaInexistente extends RuntimeException
{
    public function __construct(public readonly string $numero)
    {
        parent::__construct("La reserva {$numero} no existe en el ICG.");
    }
}
