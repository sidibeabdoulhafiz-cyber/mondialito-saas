<?php

namespace App\Mail;

use App\Models\DemandeContact;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Courriels du formulaire de contact (repris de Mondialito Sports) : alerte à l'organisation, accusé de réception
 * et réponse au demandeur.
 */
class MessageContact extends Mailable
{
    /**
     * @param  'alerte'|'accuse'|'reponse'  $sorte
     */
    public function __construct(public DemandeContact $demande, public string $sorte, public ?string $reponse = null, public ?string $piece = null, public ?string $nomPiece = null) {}

    public function envelope(): Envelope
    {
        $organisation = $this->demande->organisation;

        return new Envelope(
            subject: match ($this->sorte) {
                'alerte' => 'Nouveau message ('.$this->demande->reference.') : '.$this->demande->sujet,
                'accuse' => 'Message bien reçu ('.$this->demande->reference.') · '.$organisation->nom,
                default => 'Réponse à votre message ('.$this->demande->reference.') · '.$organisation->nom,
            },
            replyTo: $this->sorte === 'alerte'
                ? [new Address($this->demande->email, $this->demande->nom)]
                : ($organisation->email ? [new Address($organisation->email, $organisation->nom)] : []),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.message-contact', with: ['organisation' => $this->demande->organisation]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->piece ? [Attachment::fromStorageDisk('local', $this->piece)->as($this->nomPiece ?: basename($this->piece))] : [];
    }
}
