<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Correo con el respaldo completo de la base de datos adjunto. */
class RespaldoDiario extends Mailable
{
    public function __construct(public string $ruta) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Respaldo de la base de datos — ' . now(config('canchas.zona'))->format('d/m/Y'));
    }

    public function content(): Content
    {
        $kb = number_format(filesize($this->ruta) / 1024, 1);

        return new Content(htmlString: "<p>Adjunto está el respaldo completo de tu sistema de reservas ({$kb} KB).</p>"
            . '<p>Guárdalo: si algún día se pierde la información, con este archivo se restaura todo. '
            . 'Contiene datos de tus clientes: no lo compartas.</p>');
    }

    public function attachments(): array
    {
        return [Attachment::fromPath($this->ruta)->as(basename($this->ruta))->withMime('application/gzip')];
    }
}
