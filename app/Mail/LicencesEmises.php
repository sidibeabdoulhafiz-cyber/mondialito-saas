<?php

namespace App\Mail;

use App\Filament\Organisateur\Resources\Licences\LicenceResource;
use App\Models\Licence;
use App\Support\QrPng;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * Au président d'équipe (repris de Mondialito Sports) : un QR code de vérification par licence, à envoyer au joueur.
 */
class LicencesEmises extends Mailable
{
    /**
     * @param  Collection<int, Licence>  $licences
     */
    public function __construct(public Collection $licences) {}

    public function envelope(): Envelope
    {
        $nombre = $this->licences->count();

        return new Envelope(subject: ($nombre > 1 ? $nombre.' licences activées' : 'Licence activée').' · '.$this->licences->first()->equipe->nom);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.licences-emises', with: [
            'liens' => $this->licences->mapWithKeys(fn (Licence $licence): array => [$licence->id => LicenceResource::urlPublique($licence)])->all(),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->licences->map(function (Licence $licence): ?Attachment {
            $png = QrPng::donnees(LicenceResource::urlPublique($licence));

            return $png ? Attachment::fromData(fn (): string => $png, 'licence-'.$licence->numero_licence.'.png')->withMime('image/png') : null;
        })->filter()->values()->all();
    }
}
