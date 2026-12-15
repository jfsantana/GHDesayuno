<?php

namespace App\Mail;

use App\Models\CorteReporte;
use App\Models\Hotel;
use App\Models\Periodo;
use App\Support\Reportes\Reporte;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Reportes del cierre para el gerente del hotel: los 3 del hotel y el consolidado de cada restaurante. */
class ReportesDeCierre extends Mailable
{
    /** @var Collection<int, CorteReporte> */
    public Collection $adjuntos;

    public function __construct(public Hotel $hotel, public Periodo $periodo, Collection $cortes)
    {
        $this->adjuntos = $cortes->filter(fn (CorteReporte $c) => $c->tipo !== CorteReporte::RESTAURANTE_DETALLE)->values();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: filled($this->hotel->correo_remitente) ? new Address($this->hotel->correo_remitente, $this->hotel->nombre_remitente ?: $this->hotel->nombre) : null,
            subject: "Reportes del cierre {$this->periodo->codigo} · Desayunos {$this->hotel->nombre}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'correos.reportes-cierre-texto', with: [
            'hotel' => $this->hotel, 'periodo' => $this->periodo,
            'totales' => $this->adjuntos->firstWhere('tipo', CorteReporte::HOTEL_DINERO),
        ]);
    }

    public function attachments(): array
    {
        return $this->adjuntos->map(fn (CorteReporte $c) => Attachment::fromStorageDisk('local', $c->archivo)
            ->as(self::nombreArchivo($c))->withMime('application/pdf'))->all();
    }

    public static function nombreArchivo(CorteReporte $c): string
    {
        $nombre = Reporte::titulo($c->tipo).($c->restaurante ? ' - '.$c->restaurante->nombre : '');

        return Str::slug($nombre).'-'.$c->periodo->codigo.'.pdf';
    }
}
