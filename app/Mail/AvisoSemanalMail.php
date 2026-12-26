<?php

namespace App\Mail;

use App\Models\Hotel;
use App\Models\Periodo;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/** Aviso semanal informativo (V0.1 R33): desayunos y costo USD por restaurante de la semana anterior. */
class AvisoSemanalMail extends Mailable
{
    public function __construct(public Hotel $hotel, public Periodo $semana, public Collection $restaurantes, public object $total) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: filled($this->hotel->correo_remitente) ? new Address($this->hotel->correo_remitente, $this->hotel->nombre_remitente ?: $this->hotel->nombre) : null,
            subject: "Desayunos de la semana {$this->semana->codigo} · {$this->hotel->nombre}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'correos.aviso-semanal-texto');
    }
}
