<?php

namespace App\Mail;

use App\Models\Billet;
use App\Models\CommandeBillet;
use App\Support\QrPng;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * À l'acheteur (repris de Mondialito Sports) : un QR code par billet, en pièce jointe à transférer à chaque personne.
 */
class BilletsEmis extends Mailable
{
    public function __construct(public CommandeBillet $commande) {}

    public function envelope(): Envelope
    {
        $nombre = $this->commande->billets->count();

        return new Envelope(subject: ($nombre > 1 ? 'Vos '.$nombre.' billets' : 'Votre billet').' · '.$this->commande->offre->libelle);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.billets-emis', with: [
            'lien' => $this->commande->lienSansCompte('organisation.achat.billets') ?? route('billets.imprimer', ['organisation' => $this->commande->organisation->slug, 'commande' => $this->commande->ulid]),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->commande->billets->map(function (Billet $billet): ?Attachment {
            $png = QrPng::donnees($billet->lienControle());

            return $png ? Attachment::fromData(fn (): string => $png, 'billet-'.$billet->numero.'.png')->withMime('image/png') : null;
        })->filter()->values()->all();
    }
}
