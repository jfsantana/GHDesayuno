<?php

namespace App\Mail;

use App\Models\CierrePago;
use App\Models\Hotel;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Cierre de pago (V0.1 R35) o su reverso (R37), con el reporte en PDF. */
class CierrePagoMail extends Mailable
{
    public function __construct(public ?Hotel $hotel, public CierrePago $cierre, public bool $reverso, public string $pdf) {}

    public function envelope(): Envelope
    {
        $restaurante = $this->cierre->restaurante->nombre;

        return new Envelope(
            from: filled($this->hotel?->correo_remitente) ? new Address($this->hotel->correo_remitente, $this->hotel->nombre_remitente ?: $this->hotel->nombre) : null,
            subject: ($this->reverso ? 'Corrección: se revirtió el cierre de pago' : 'Cierre de pago')." · {$restaurante} · {$this->cierre->dias()}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'correos.cierre-pago-texto');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, $this->cierre->nombreArchivo())->withMime('application/pdf')];
    }
}
