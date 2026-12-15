<?php

namespace App\Support\Icg;

use RuntimeException;
use Throwable;

/** El ICG no respondió. El mensaje es para recepción; el detalle técnico queda en el registro. */
class IcgNoDisponible extends RuntimeException
{
    public const MENSAJE = 'No hay conexión con el sistema de reservas (ICG). Intenta de nuevo en unos minutos; si sigue igual, avisa a soporte.';

    public static function por(?Throwable $causa = null): self
    {
        return new self(self::MENSAJE, 0, $causa);
    }
}
