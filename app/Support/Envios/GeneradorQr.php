<?php

namespace App\Support\Envios;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** QR en PNG generado en el servidor (con GD), para incrustarlo en el correo. */
final class GeneradorQr
{
    public static function png(string $texto): string
    {
        $opciones = new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => 8,
            'addQuietzone' => true,
        ]);

        return (new QRCode($opciones))->render($texto);
    }
}
