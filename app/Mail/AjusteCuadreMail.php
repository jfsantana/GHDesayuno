<?php

namespace App\Mail;

use App\Models\Ajuste;
use App\Models\Hotel;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Aviso al gerente de cada ajuste de cuadre del financiero (V0.1 R38). */
class AjusteCuadreMail extends Mailable
{
    public function __construct(public Hotel $hotel, public Ajuste $ajuste) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: filled($this->hotel->correo_remitente) ? new Address($this->hotel->correo_remitente, $this->hotel->nombre_remitente ?: $this->hotel->nombre) : null,
            subject: "Ajuste de cuadre · {$this->ajuste->restaurante->nombre} · {$this->ajuste->dia->format('d/m/Y')}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'correos.ajuste-cuadre-texto');
    }
}
