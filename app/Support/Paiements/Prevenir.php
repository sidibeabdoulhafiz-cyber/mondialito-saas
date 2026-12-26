<?php

namespace App\Support\Paiements;

use App\Filament\Equipe\Pages\PagePaiement;
use App\Filament\Organisateur\Resources\Paiements\PaiementResource;
use App\Mail\MessagePlateforme;
use App\Models\EmailJournal;
use App\Models\Paiement;
use App\Support\Organisations\Moderation;
use App\Support\Sms\Sms;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mails des paiements (repris de Mondialito Sports : JustificatifRecu et PaiementTraite). Un e-mail qui ne part pas ne
 * bloque jamais un paiement.
 */
final class Prevenir
{
    /**
     * Billets et licences ont déjà leur e-mail, avec les QR codes.
     */
    public static function paiementConfirme(Paiement $paiement): void
    {
        if (in_array($paiement->objet, ['inscriptions', 'votes'], true)) {
            self::client($paiement, 'Paiement confirmé · '.$paiement->reference, [$paiement->libelle().' : '.$paiement->montantAffiche().'.', $paiement->suivi()['confirme']]);
            self::sms($paiement, 'paiement', $paiement->reference.' : paiement de '.$paiement->montantAffiche().' confirme.');
        }
    }

    /**
     * Achat sans compte : son lien secret, pour le payer plus tard et le retrouver.
     */
    public static function achatSansCompte(Paiement $paiement): void
    {
        self::client($paiement, 'Votre achat à payer · '.$paiement->reference, [$paiement->libelle().' : '.$paiement->montantAffiche().'.', $paiement->suivi()['attente'], 'Gardez ce message : son lien ouvre votre achat sans mot de passe.']);
        self::sms($paiement, 'achat', 'Achat a payer : '.$paiement->montantAffiche().'. Votre lien : '.PagePaiement::urlDe($paiement));
    }

    public static function recuRefuse(Paiement $paiement): void
    {
        self::client($paiement, 'Reçu à renvoyer · '.$paiement->reference, [$paiement->libelle().' : votre reçu n’a pas été accepté.', (string) $paiement->motif_refus, 'Vous pouvez envoyer un nouveau reçu.']);
        self::sms($paiement, 'recu', 'Recu refuse pour '.$paiement->reference.'. Renvoyez-le : '.PagePaiement::urlDe($paiement));
    }

    public static function recuAVerifier(Paiement $paiement): void
    {
        self::organisation($paiement, 'Reçu Wave à vérifier · '.$paiement->reference, [$paiement->libelle().' : '.$paiement->montantAffiche().'.', 'Comparez le reçu avec votre compte Wave, puis validez ou refusez.']);
    }

    public static function argentTardif(Paiement $paiement): void
    {
        self::organisation($paiement, 'Paiement à rembourser · '.$paiement->reference, [
            'Un client a payé '.$paiement->montantAffiche().' après l’annulation de son achat. Rien ne lui a été délivré.', 'Remboursez-le, puis notez-le dans « Paiements ».',
        ]);
    }

    /**
     * Seulement l'acheteur sans compte : lui seul a donné un numéro pour cet achat.
     */
    private static function sms(Paiement $paiement, string $objet, string $texte): void
    {
        Sms::envoyer($objet, $paiement->payable?->client_telephone, $paiement->organisation->nom.' - '.$texte);
    }

    /**
     * @param  list<string>  $lignes
     */
    private static function client(Paiement $paiement, string $sujet, array $lignes): void
    {
        self::envoyer($paiement->emailDuClient(), $sujet, $lignes, PagePaiement::urlDe($paiement), 'Voir mon paiement');
    }

    /**
     * @param  list<string>  $lignes
     */
    private static function organisation(Paiement $paiement, string $sujet, array $lignes): void
    {
        self::envoyer($paiement->organisation->email ?: Moderation::proprietaire($paiement->organisation)?->email, $sujet, $lignes,
            PaiementResource::getUrl('index', panel: 'organisateur', tenant: $paiement->organisation), 'Ouvrir les paiements');
    }

    /**
     * @param  list<string>  $lignes
     */
    private static function envoyer(?string $email, string $sujet, array $lignes, string $lien, string $bouton): void
    {
        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new MessagePlateforme($sujet, array_values(array_filter($lignes)), $lien, $bouton));
            EmailJournal::envoye($email, $sujet, 'Paiement');
        } catch (Throwable $erreur) {
            report($erreur);
            EmailJournal::echec($email, $sujet, 'Paiement', $erreur);
        }
    }
}
