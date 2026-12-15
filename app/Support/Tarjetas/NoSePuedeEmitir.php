<?php

namespace App\Support\Tarjetas;

use RuntimeException;

/** La tarjeta no se emite (o no se reenvía). El mensaje es para recepción, en español. */
class NoSePuedeEmitir extends RuntimeException
{
    /** La escritura del contacto en el ICG falló: recepción puede reintentar o emitir sin guardarlo. */
    public bool $contactoNoGuardado = false;

    public static function contactoNoGuardado(): self
    {
        $e = new self('No se pudo guardar el contacto en el ICG. Intenta de nuevo, o emite la tarjeta sin guardarlo en el ICG.');
        $e->contactoNoGuardado = true;

        return $e;
    }
}
