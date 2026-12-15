<?php

namespace App\Support\Entregas;

use RuntimeException;

/** No hay ninguna tasa de cambio: no se puede registrar el costo en Bs, así que no se entrega. */
class SinTasa extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('No hay tasa de cambio registrada: avisa al administrador. No se entregó nada.');
    }
}
