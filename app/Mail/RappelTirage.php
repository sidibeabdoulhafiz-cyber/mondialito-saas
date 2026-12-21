<?php

namespace App\Mail;

use App\Models\Tournoi;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Rappel du tirage au sort envoyé aux présidents d'équipe (repris de Mondialito Sports).
 */
class RappelTirage extends Mailable
{
    public function __construct(public Tournoi $tournoi, public User $president) {}

    public function envelope(): Envelope
    {
        $organisation = $this->tournoi->organisation;

        return new Envelope(
            subject: 'Rappel : tirage au sort '.mb_strtolower($this->tournoi->compteTirage() ?? '').' · '.$this->tournoi->nom,
            replyTo: $organisation->email ? [new Address($organisation->email, $organisation->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.rappel-tirage', with: [
            'organisation' => $this->tournoi->organisation,
            'prenom' => Str::of($this->president->name)->before(' '),
            'quand' => ucfirst($this->tournoi->tirage_at->translatedFormat('l j F')).' à '.$this->tournoi->tirage_at->format('H\hi'),
            'lien' => route('organisation.tournoi', ['organisation' => $this->tournoi->organisation->slug, 'tournoi' => $this->tournoi->slug]),
        ]);
    }
}
