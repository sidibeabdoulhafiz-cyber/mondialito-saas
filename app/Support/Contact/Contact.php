<?php

namespace App\Support\Contact;

use App\Mail\MessageContact;
use App\Models\DemandeContact;
use App\Models\EmailJournal;
use App\Models\HistoriqueContact;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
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
    public static function repondre(DemandeContact $demande, User $par, string $texte, ?UploadedFile $piece = null): bool
    {
        $texte = trim($texte);

        if ($texte === '') {
            throw ValidationException::withMessages(['texte' => 'Écrivez la réponse.']);
        }

        $chemin = $nom = null;

        // Pièce jointe facultative, gardée hors du dossier public (repris de Mondialito Sports).
        if ($piece) {
            $nom = mb_substr((string) preg_replace('/[^\pL\pN._ -]/u', '_', $piece->getClientOriginalName()) ?: 'piece-jointe', 0, 120);
            $chemin = $piece->store('contact/'.$demande->organisation_id.'/'.$demande->id, 'local');
        }

        $envoye = self::envoyer($demande->email, new MessageContact($demande, 'reponse', $texte, $chemin ?: null, $nom));
        HistoriqueContact::query()->create(['demande_contact_id' => $demande->id, 'user_id' => $par->id, 'type' => $envoye ? 'reponse' : 'echec',
            'contenu' => $texte, 'piece_jointe' => $chemin ?: null, 'piece_jointe_nom' => $nom]);

        if ($envoye && in_array($demande->statut, ['nouvelle', 'en_cours'], true)) {
            self::changerStatut($demande, $par, 'en_attente');
        }

        return $envoye;
    }

    /**
     * Confie la demande à une personne du staff (ou à personne). Une nouvelle demande passe « en cours ».
     *
     * @throws ValidationException
     */
    public static function assigner(DemandeContact $demande, User $par, ?int $userId): void
    {
        $cible = $userId ? User::query()->find($userId) : null;

        if ($userId && ! ($cible && $demande->organisation->roleDe($cible)?->estStaff())) {
            throw ValidationException::withMessages(['assigne_a' => 'Seule une personne du staff peut suivre une demande.']);
        }

        $demande->forceFill(['assigne_a' => $cible?->id])->save();
        HistoriqueContact::query()->create(['demande_contact_id' => $demande->id, 'user_id' => $par->id, 'type' => 'assignation',
            'contenu' => $cible ? 'Suivie par '.$cible->name : 'Plus personne n’est assigné']);

        if ($demande->statut === 'nouvelle' && $cible) {
            self::changerStatut($demande, $par, 'en_cours');
        }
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
