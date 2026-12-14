<?php

namespace App\Support\Envios;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Mail;

/**
 * Fuera de production, ningún correo ni WhatsApp llega a su destino real (CLAUDE.md §6 regla 16).
 *
 * - Correo: si hay MAIL_DESVIO_PRUEBAS, todo correo va a ese buzón; si no, el correo se escribe en el log.
 * - WhatsApp: si hay WHATSAPP_DESVIO_PRUEBAS, todo mensaje va a ese número; si no, no se envía.
 */
class DesvioPruebas
{
    public static function activo(Application $app): bool
    {
        return ! $app->environment('production');
    }

    public static function aplicarAlCorreo(Application $app): void
    {
        if (! self::activo($app)) {
            return;
        }

        $buzon = config('desayunos.desvio.correo');

        if (filled($buzon)) {
            Mail::alwaysTo($buzon);

            return;
        }

        if (! in_array(config('mail.default'), ['log', 'array'], true)) {
            config(['mail.default' => 'log']);
        }
    }

    /**
     * Número al que debe salir un WhatsApp. Devuelve null cuando no se debe enviar.
     */
    public static function destinoWhatsapp(Application $app, string $numero): ?string
    {
        if (! self::activo($app)) {
            return $numero;
        }

        $desvio = config('desayunos.desvio.whatsapp');

        return filled($desvio) ? $desvio : null;
    }
}
