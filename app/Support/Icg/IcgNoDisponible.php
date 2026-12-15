<?php

namespace App\Support\Icg;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** El ICG no respondió. El mensaje es para recepción; el detalle técnico queda en el registro. */
class IcgNoDisponible extends RuntimeException
{
    public const MENSAJE = 'No hay conexión con el sistema de reservas (ICG). Intenta de nuevo en unos minutos; si sigue igual, avisa a soporte.';

    public static function por(?Throwable $causa = null): self
    {
        // El detalle técnico (sin datos del huésped) queda en el registro para soporte.
        Log::warning('ICG no disponible: '.($causa ? get_class($causa).': '.$causa->getMessage() : 'falta configurar la conexión icg'));

        return new self(self::MENSAJE, 0, $causa);
    }
}
