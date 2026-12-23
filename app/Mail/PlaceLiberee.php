<?php

namespace App\Mail;

use App\Filament\Equipe\Resources\Equipes\EquipeResource;
use App\Models\Equipe;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Au président d'une équipe en liste d'attente : une place s'est libérée.
 */
class PlaceLiberee extends Mailable
{
    public function __construct(public Equipe $equipe) {}

    public function envelope(): Envelope
    {
        $organisation = $this->equipe->organisation;

        return new Envelope(
            subject: 'Une place s’est libérée pour '.$this->equipe->nom.' · '.$this->equipe->tournoi->nom,
            replyTo: $organisation->email ? [new Address($organisation->email, $organisation->nom)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.place-liberee', with: [
            'prenom' => Str::of($this->equipe->president->name)->before(' '),
            'aPayer' => $this->equipe->fraisAPayerEnLigne(),
            'lien' => EquipeResource::getUrl('view', ['record' => $this->equipe], panel: 'equipe', tenant: $this->equipe->organisation),
        ]);
    }
}
