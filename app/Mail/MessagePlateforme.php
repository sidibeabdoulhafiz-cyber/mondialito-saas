<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Message court de la plateforme : nouvelle demande d'accès, décision sur un accès ou un niveau.
 */
class MessagePlateforme extends Mailable
{
    /**
     * @param  list<string>  $lignes
     */
    public function __construct(public string $sujet, public array $lignes, public string $lien, public ?string $bouton) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->sujet);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.message-plateforme');
    }
}
