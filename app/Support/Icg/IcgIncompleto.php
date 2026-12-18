<?php

namespace App\Support\Icg;

/**
 * El ICG responde, pero en la base puente falta un procedimiento o su permiso.
 * Es un IcgNoDisponible para todo lo demás (la reserva queda pendiente, etc.);
 * solo cambia el mensaje, para que soporte sepa qué instalar.
 */
class IcgIncompleto extends IcgNoDisponible
{
    public function __construct(string $mensaje, public readonly string $procedimiento, ?\Throwable $causa = null)
    {
        parent::__construct($mensaje, 0, $causa);
    }
}
