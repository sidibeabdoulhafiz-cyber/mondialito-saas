<?php

namespace App\Mail;

use App\Models\Tournoi;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Calendrier des matchs de poules envoyé aux présidents (repris de Mondialito Sports) : PDF joint et image de la
 * 1re page.
 */
class CalendrierPoules extends Mailable
{
    public function __construct(public Tournoi $tournoi, public User $president, public string $pdf, public string $nomFichier, public ?string $image = null) {}

    public function envelope(): Envelope
    {
        $organisation = $this->tournoi->organisation;

        return new Envelope(
            subject: 'Calendrier des matchs de poules · '.$this->tournoi->nom,
            replyTo: $organisation->email ? [new Address($organisation->email, $organisation->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.calendrier-poules', with: [
            'organisation' => $this->tournoi->organisation,
            'prenom' => Str::of($this->president->name)->before(' '),
            'lien' => route('organisation.tournoi', ['organisation' => $this->tournoi->organisation->slug, 'tournoi' => $this->tournoi->slug]),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return array_values(array_filter([
            Attachment::fromData(fn (): string => $this->pdf, $this->nomFichier.'.pdf')->withMime('application/pdf'),
            $this->image ? Attachment::fromData(fn (): string => (string) file_get_contents($this->image), $this->nomFichier.'.jpg')->withMime('image/jpeg') : null,
        ]));
    }
}
