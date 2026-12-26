<?php

namespace App\Support\Entregas;

use RuntimeException;

/** No hay ninguna tasa de cambio guardada (referencia del cierre de pago, V0.1 R31). */
class SinTasa extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('No hay tasa de cambio registrada en el ICG.');
    }
}
