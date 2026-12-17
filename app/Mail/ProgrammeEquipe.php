<?php

namespace App\Mail;

use App\Models\Equipe;
use App\Models\Rencontre;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * Au président : les rencontres de son équipe après une programmation ou un tableau publié (repris de Mondialito Sports).
 */
class ProgrammeEquipe extends Mailable
{
    /**
     * @param  Collection<int, Rencontre>  $matchs
     */
    public function __construct(public Equipe $equipe, public Collection $matchs, public string $contexte) {}

    public function envelope(): Envelope
    {
        $organisation = $this->equipe->organisation;

        return new Envelope(
            subject: $this->contexte.' · '.$this->equipe->nom.' · '.($this->equipe->tournoi?->nom ?? $organisation->nom),
            replyTo: $organisation->email ? [new Address($organisation->email, $organisation->nom)] : [],
        );
    }

    public function content(): Content
    {
        $organisation = $this->equipe->organisation;

        return new Content(markdown: 'mail.programme-equipe', with: [
            'organisation' => $organisation,
            'lien' => $this->equipe->tournoi
                ? route('organisation.tournoi', ['organisation' => $organisation->slug, 'tournoi' => $this->equipe->tournoi->slug])
                : route('organisation.accueil', ['organisation' => $organisation->slug]),
        ]);
    }
}
