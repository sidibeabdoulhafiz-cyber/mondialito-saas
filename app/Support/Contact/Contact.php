<?php

namespace App\Support\Contact;

use App\Mail\MessageContact;
use App\Models\DemandeContact;
use App\Models\EmailJournal;
use App\Models\HistoriqueContact;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Demandes de contact (reprise de Mondialito Sports : ContactService) : référence, accusé de réception au demandeur,
 * alerte à l'organisation, puis suivi par son staff (statut, notes internes, réponses par e-mail).
 */
final class Contact
{
    /**
     * @param  array{nom: string, email: string, telephone?: ?string, sujet: string, message: string}  $donnees
     */
    public static function creer(Organisation $organisation, array $donnees): DemandeContact
    {
        $demande = DB::transaction(function () use ($donnees): DemandeContact {
            $demande = DemandeContact::query()->create($donnees);
            HistoriqueContact::query()->create(['demande_contact_id' => $demande->id, 'type' => 'creation']);

            return $demande;
        });

        // L'organisation est prévenue ; le demandeur reçoit sa référence. Un échec d'envoi n'empêche pas l'enregistrement.
        foreach (self::destinatairesDe($organisation) as $adresse) {
            self::envoyer($adresse, new MessageContact($demande, 'alerte'));
        }

        self::envoyer($demande->email, new MessageContact($demande, 'accuse'));

        return $demande;
    }

    /**
     * L'adresse de l'organisation, sinon celles de ses administrateurs.
     *
     * @return list<string>
     */
    public static function destinatairesDe(Organisation $organisation): array
    {
        if ($organisation->email) {
            return [$organisation->email];
        }

        return $organisation->membres()->get()->filter(fn (User $user): bool => $organisation->roleDe($user)?->peutAdministrer() ?? false)
            ->pluck('email')->values()->all();
    }

    /**
     * @throws ValidationException
     */
    public static function repondre(DemandeContact $demande, User $par, string $texte): bool
    {
        $texte = trim($texte);

        if ($texte === '') {
            throw ValidationException::withMessages(['texte' => 'Écrivez la réponse.']);
        }

        $envoye = self::envoyer($demande->email, new MessageContact($demande, 'reponse', $texte));
        HistoriqueContact::query()->create(['demande_contact_id' => $demande->id, 'user_id' => $par->id, 'type' => $envoye ? 'reponse' : 'echec', 'contenu' => $texte]);

        if ($envoye && in_array($demande->statut, ['nouvelle', 'en_cours'], true)) {
            self::changerStatut($demande, $par, 'en_attente');
        }

        return $envoye;
    }

    public static function noter(DemandeContact $demande, User $par, string $note): void
    {
        HistoriqueContact::query()->create(['demande_contact_id' => $demande->id, 'user_id' => $par->id, 'type' => 'note', 'contenu' => mb_substr(trim($note), 0, 5000)]);
    }

    public static function changerStatut(DemandeContact $demande, User $par, string $statut): void
    {
        abort_unless(array_key_exists($statut, DemandeContact::STATUTS), 422);

        if ($demande->statut === $statut) {
            return;
        }

        $avant = $demande->libelleStatut();
        $demande->forceFill(['statut' => $statut, 'traitee_at' => $statut === 'traitee' ? now() : $demande->traitee_at])->save();
        HistoriqueContact::query()->create(['demande_contact_id' => $demande->id, 'user_id' => $par->id, 'type' => 'statut', 'contenu' => $avant.' → '.$demande->libelleStatut()]);
    }

    private static function envoyer(string $adresse, MessageContact $mail): bool
    {
        $sujet = $mail->envelope()->subject;

        try {
            Mail::to($adresse)->send($mail);
            EmailJournal::envoye($adresse, $sujet, 'MessageContact');

            return true;
        } catch (Throwable $erreur) {
            report($erreur);
            EmailJournal::echec($adresse, $sujet, 'MessageContact', $erreur);

            return false;
        }
    }
}
