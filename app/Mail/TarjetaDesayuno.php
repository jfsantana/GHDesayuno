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

    public function __construct(public Tarjeta $tarjeta, ?string $nombre = null, bool $actualizado = false)
    {
        $this->datos = MensajeTarjeta::datos($tarjeta, $nombre, $actualizado);
    }

    public function envelope(): Envelope
    {
        $hotel = Hotel::actual();
        $remitente = filled($hotel?->correo_remitente)
            ? new Address($hotel->correo_remitente, $hotel->nombre_remitente ?: $this->datos['hotel'])
            : null;

        return new Envelope(
            from: $remitente,
            subject: ($this->datos['actualizado'] ? 'Sus desayunos se actualizaron · ' : 'Su tarjeta de desayuno · ').$this->datos['hotel'],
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
