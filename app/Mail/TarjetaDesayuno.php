<?php

namespace App\Mail;

use App\Models\Hotel;
use App\Models\Tarjeta;
use App\Support\Envios\GeneradorQr;
use App\Support\Envios\MensajeTarjeta;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Correo con la tarjeta de desayuno y su QR incrustado (SPEC §4). */
class TarjetaDesayuno extends Mailable
{
    public array $datos;

    public function __construct(public Tarjeta $tarjeta)
    {
        $this->datos = MensajeTarjeta::datos($tarjeta);
    }

    public function envelope(): Envelope
    {
        $hotel = Hotel::actual();
        $remitente = filled($hotel?->correo_remitente)
            ? new Address($hotel->correo_remitente, $hotel->nombre_remitente ?: $this->datos['hotel'])
            : null;

        return new Envelope(
            from: $remitente,
            subject: 'Su tarjeta de desayuno · '.$this->datos['hotel'],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'correos.tarjeta',
            text: 'correos.tarjeta-texto',
            with: ['datos' => $this->datos, 'qr' => GeneradorQr::png($this->datos['url'])],
        );
    }
}
