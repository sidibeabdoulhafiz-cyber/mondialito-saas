<?php

namespace App\Support\Equipes;

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\JournalAction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Effectif d'une équipe (repris de Mondialito Sports) : le président, comme l'organisation, ajoute et corrige
 * ses joueurs ; un joueur n'est retiré qu'avec l'accord de l'organisation.
 *
 * Règles du tournoi appliquées ici :
 *  - plafond de joueurs par équipe (tournois.max_joueurs_equipe) ;
 *  - un joueur déjà inscrit dans une autre équipe encore en lice est refusé ; il est accepté (« mercenaire »)
 *    si cette équipe est disqualifiée, refusée ou éliminée, ou s'il vient d'ailleurs (inconnu du tournoi).
 */
class Effectif
{
    /** Âge minimum d'un joueur (date de naissance facultative, mais jamais invraisemblable). */
    public const AGE_MINIMUM = 7;

    public const AGE_MAXIMUM = 70;

    /** Côté de la photo carrée enregistrée, en pixels. */
    public const TAILLE_PHOTO = 480;

    /**
     * Règles affichées au président, en clair, au-dessus de son effectif.
     *
     * @return list<string>
     */
    public static function regles(Equipe $equipe): array
    {
        $maximum = $equipe->tournoi->max_joueurs_equipe;

        return array_values(array_filter([
            'Vous voyez, ajoutez et corrigez vous-même les joueurs de votre équipe (nom, prénom, poste, maillot…).',
            'Vous ne pouvez pas supprimer un joueur : vous demandez son retrait en expliquant pourquoi, et l’organisation accepte ou refuse. Un joueur qui a déjà joué (but ou carton) reste dans l’historique : il est seulement désactivé.',
            $maximum ? 'Votre effectif compte au plus '.$maximum.' joueurs.' : null,
            'Un joueur déjà inscrit dans une autre équipe encore en lice est refusé. Il peut vous rejoindre (« mercenaire ») si son équipe est disqualifiée ou éliminée, ou s’il vient d’ailleurs.',
        ]));
    }

    /**
     * L'organisation (propriétaire, administrateurs) gère tous les effectifs ; un président gère ceux de ses équipes.
     */
    public static function peutGerer(?User $user, ?Equipe $equipe): bool
    {
        if ($user === null || $equipe === null) {
            return false;
        }

        $role = $equipe->organisation->roleDe($user);

        return ($role?->peutAdministrer() ?? false)
            || ($role === RoleOrganisation::PresidentEquipe && (int) $equipe->president_id === (int) $user->getKey());
    }

    /**
     * L'équipe doit être en lice. Tournoi fermé (brouillon, terminé, annulé) : seule l'organisation modifie,
     * ou le président pendant une autorisation exceptionnelle.
     */
    public static function peutModifier(Equipe $equipe, ?User $par = null): bool
    {
        $par ??= auth()->user();

        if (! $equipe->estEnLice()) {
            return false;
        }

        return ! $equipe->estVerrouillee() || ($par && ($equipe->organisation->roleDe($par)?->peutAdministrer() ?? false));
    }

    /**
     * Message montré au président quand le tournoi est fermé.
     */
    public static function messageVerrou(Equipe $equipe): string
    {
        return 'Le tournoi « '.$equipe->tournoi->nom.' » est fermé : les joueurs et les licences ne peuvent plus être modifiés. '
            .'Pour un changement indispensable, faites une demande exceptionnelle à l’organisation.';
    }

    /**
     * Tournoi fermé : le président demande une modification exceptionnelle.
     *
     * @throws ValidationException
     */
    public static function demanderDeverrouillage(User $par, Equipe $equipe, string $motif): void
    {
        abort_unless(self::peutGerer($par, $equipe), 403);
        $motif = trim($motif);

        if (! $equipe->estVerrouillee()) {
            throw ValidationException::withMessages(['motif' => 'L’effectif de cette équipe peut déjà être modifié.']);
        }

        if (mb_strlen($motif) < 10) {
            throw ValidationException::withMessages(['motif' => 'Expliquez en une phrase ce que vous devez modifier et pourquoi.']);
        }

        if ($equipe->deverrouillage_demande_at) {
            throw ValidationException::withMessages(['motif' => 'Une demande est déjà en cours d’étude.']);
        }

        $equipe->forceFill(['deverrouillage_demande_at' => now(), 'deverrouillage_motif' => mb_substr($motif, 0, 500), 'deverrouillage_reponse' => null])->save();
    }

    /**
     * L'organisation autorise les modifications pour quelques jours (avec ou sans demande du président).
     */
    public static function accorderDeverrouillage(Equipe $equipe, int $jours): void
    {
        $equipe->forceFill([
            'deverrouillage_demande_at' => null,
            'deverrouille_jusqu_au' => now()->addDays(max(1, min(30, $jours)))->endOfDay(),
            'deverrouillage_reponse' => 'Accordée',
        ])->save();
    }

    public static function refuserDeverrouillage(Equipe $equipe, ?string $reponse = null): void
    {
        $equipe->forceFill([
            'deverrouillage_demande_at' => null,
            'deverrouille_jusqu_au' => null,
            'deverrouillage_reponse' => filled($reponse) ? mb_substr(trim($reponse), 0, 300) : 'Refusée',
        ])->save();
    }

    public static function retirerDeverrouillage(Equipe $equipe): void
    {
        $equipe->forceFill(['deverrouille_jusqu_au' => null])->save();
    }

    /**
     * Nombre maximum de joueurs (null : sans limite).
     */
    public static function plafond(Equipe $equipe): ?int
    {
        $maximum = $equipe->tournoi->max_joueurs_equipe;

        return $maximum ? (int) $maximum : null;
    }

    public static function nombreActifs(Equipe $equipe): int
    {
        return $equipe->joueurs()->actifs()->count();
    }

    public static function placesRestantes(Equipe $equipe): ?int
    {
        $maximum = self::plafond($equipe);

        return $maximum === null ? null : max(0, $maximum - self::nombreActifs($equipe));
    }

    /**
     * Nom ou prénom comparé sans accents, majuscules ni espaces en trop.
     */
    public static function normaliser(?string $valeur): string
    {
        return Str::of((string) $valeur)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
    }

    /**
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     */
    public static function ajouter(User $par, Equipe $equipe, array $donnees): Joueur
    {
        self::verifierAutorisation($par, $equipe);
        $donnees = self::nettoyer($donnees);
        self::verifierAge($donnees['date_naissance'] ?? null);

        $restantes = self::placesRestantes($equipe);
        if ($restantes !== null && $restantes <= 0) {
            throw ValidationException::withMessages(['nom' => 'Votre équipe a atteint le maximum de '.self::plafond($equipe).' joueurs fixé par le tournoi.']);
        }

        self::verifierMercenaire($equipe, $donnees);

        $joueur = new Joueur($donnees);
        $joueur->equipe()->associate($equipe);
        $joueur->est_actif = true;
        $joueur->save();

        return $joueur;
    }

    /**
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     */
    public static function corriger(User $par, Joueur $joueur, array $donnees): Joueur
    {
        self::verifierAutorisation($par, $joueur->equipe);
        $donnees = self::nettoyer($donnees);
        self::verifierAge($donnees['date_naissance'] ?? null);
        self::verifierMercenaire($joueur->equipe, $donnees, $joueur->getKey());

        $anciennePhoto = $joueur->photo;
        $joueur->update($donnees);

        if ($anciennePhoto && $anciennePhoto !== $joueur->photo) {
            Storage::disk('public')->delete($anciennePhoto);
        }

        return $joueur;
    }

    /**
     * Le président demande le retrait d'un joueur : l'organisation décide.
     *
     * @throws ValidationException
     */
    public static function demanderRetrait(User $par, Joueur $joueur, string $motif): void
    {
        abort_unless(self::peutGerer($par, $joueur->equipe), 403);

        $motif = trim($motif);

        if (mb_strlen($motif) < 5) {
            throw ValidationException::withMessages(['motif' => 'Expliquez en quelques mots pourquoi ce joueur doit être retiré.']);
        }

        if ($joueur->retrait_demande_at) {
            throw ValidationException::withMessages(['motif' => 'Une demande de retrait est déjà en attente pour ce joueur.']);
        }

        $joueur->forceFill(['retrait_demande_at' => now(), 'retrait_motif' => $motif, 'retrait_reponse' => null])->save();
    }

    public static function annulerDemande(User $par, Joueur $joueur): void
    {
        abort_unless(self::peutGerer($par, $joueur->equipe), 403);

        $joueur->forceFill(['retrait_demande_at' => null, 'retrait_motif' => null])->save();
    }

    /**
     * Retrait accepté (ou décidé par l'organisation) : un joueur qui a un historique est désactivé,
     * sinon il est supprimé. Retourne « desactive » ou « supprime ».
     */
    public static function retirer(Joueur $joueur): string
    {
        return DB::transaction(function () use ($joueur): string {
            JournalAction::noter((int) $joueur->organisation_id, 'joueur', $joueur->nomComplet().' ('.$joueur->equipe->nom.')'.($joueur->retrait_motif ? ' : '.$joueur->retrait_motif : ''));

            if ($joueur->aUnHistorique()) {
                $joueur->forceFill([
                    'est_actif' => false,
                    'retrait_demande_at' => null,
                    'retrait_motif' => null,
                    'retrait_reponse' => 'Retrait accepté.',
                ])->save();

                return 'desactive';
            }

            if ($joueur->photo) {
                Storage::disk('public')->delete($joueur->photo);
            }

            $joueur->delete();

            return 'supprime';
        });
    }

    public static function refuserRetrait(Joueur $joueur, ?string $reponse = null): void
    {
        $joueur->forceFill([
            'retrait_demande_at' => null,
            'retrait_motif' => null,
            'retrait_reponse' => $reponse ?: 'Demande refusée par l’organisation.',
        ])->save();
    }

    /**
     * Photo d'un joueur : réenregistrée en JPEG carré (recadrée au centre, un peu vers le haut). Le fichier envoyé
     * n'est jamais gardé tel quel : ce qui pourrait s'y cacher (script, position GPS des métadonnées) disparaît.
     *
     * @throws ValidationException
     */
    public static function enregistrerPhoto(string $cheminEnvoye): string
    {
        $disque = Storage::disk('public');
        $image = @imagecreatefromstring((string) $disque->get($cheminEnvoye));
        $disque->delete($cheminEnvoye);

        if (! $image) {
            throw ValidationException::withMessages(['photo' => 'Cette image est illisible. Essayez une autre photo.']);
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        $cote = min($largeur, $hauteur);
        $x = intdiv($largeur - $cote, 2);
        $y = (int) round(($hauteur - $cote) * 0.3);

        $carre = imagecreatetruecolor(self::TAILLE_PHOTO, self::TAILLE_PHOTO);
        imagefill($carre, 0, 0, (int) imagecolorallocate($carre, 255, 255, 255));
        imagecopyresampled($carre, $image, 0, 0, $x, $y, self::TAILLE_PHOTO, self::TAILLE_PHOTO, $cote, $cote);

        ob_start();
        imagejpeg($carre, null, 82);
        $jpeg = (string) ob_get_clean();

        $chemin = 'joueurs/'.Str::random(32).'.jpg';
        $disque->put($chemin, $jpeg);

        return $chemin;
    }

    /**
     * @throws ValidationException
     */
    public static function verifierAge(mixed $date): void
    {
        if (blank($date)) {
            return;
        }

        $naissance = Carbon::parse($date)->startOfDay();

        if ($naissance->gt(now()->subYears(self::AGE_MINIMUM)->startOfDay())) {
            throw ValidationException::withMessages(['date_naissance' => 'Un joueur doit avoir au moins '.self::AGE_MINIMUM.' ans : vérifiez la date de naissance.']);
        }

        if ($naissance->lt(now()->subYears(self::AGE_MAXIMUM))) {
            throw ValidationException::withMessages(['date_naissance' => 'Date de naissance invraisemblable : vérifiez l’année.']);
        }
    }

    /**
     * Le même joueur (nom + prénom, et date de naissance quand elle est connue des deux côtés) figure-t-il déjà
     * dans une autre équipe du tournoi qui est encore en lice ? Retourne cette équipe, sinon null.
     */
    public static function equipeEnLiceDeCeJoueur(Equipe $equipe, string $nom, string $prenom, mixed $naissance = null, ?int $sauf = null): ?Equipe
    {
        $nom = self::normaliser($nom);
        $prenom = self::normaliser($prenom);
        $dateNaissance = filled($naissance) ? Carbon::parse($naissance)->toDateString() : null;

        $autres = Joueur::query()
            ->with('equipe')
            ->whereHas('equipe', fn ($query) => $query->where('tournoi_id', $equipe->tournoi_id)->whereKeyNot($equipe->getKey()))
            ->actifs()
            ->when($sauf, fn ($query) => $query->whereKeyNot($sauf))
            ->get();

        foreach ($autres as $joueur) {
            if (self::normaliser($joueur->nom) !== $nom || self::normaliser($joueur->prenom) !== $prenom) {
                continue;
            }

            $sienne = $joueur->date_naissance?->toDateString();
            if ($dateNaissance !== null && $sienne !== null && $dateNaissance !== $sienne) {
                continue;   // deux personnes différentes qui portent le même nom
            }

            if ($joueur->equipe->estEnLice()) {
                return $joueur->equipe;
            }
        }

        return null;
    }

    private static function verifierAutorisation(User $par, Equipe $equipe): void
    {
        abort_unless(self::peutGerer($par, $equipe), 403);

        if (! $equipe->organisation->aLaFonction(Fonction::Effectifs)) {
            throw ValidationException::withMessages(['nom' => $equipe->organisation->messageFonctionFermee(Fonction::Effectifs)]);
        }

        if (! self::peutModifier($equipe, $par)) {
            throw ValidationException::withMessages(['nom' => $equipe->estEnLice() && $equipe->estVerrouillee()
                ? self::messageVerrou($equipe)
                : 'L’effectif de cette équipe ne peut plus être modifié (équipe refusée ou disqualifiée).']);
        }
    }

    /**
     * Même joueur deux fois dans l'équipe, ou numéro de maillot déjà porté : refusé.
     *
     * @param  array<string, mixed>  $donnees
     */
    private static function verifierDoublonEquipe(Equipe $equipe, array $donnees, ?int $sauf = null): void
    {
        $nom = self::normaliser($donnees['nom'] ?? '');
        $prenom = self::normaliser($donnees['prenom'] ?? '');
        $naissance = filled($donnees['date_naissance'] ?? null) ? Carbon::parse($donnees['date_naissance'])->toDateString() : null;

        $joueurs = $equipe->joueurs()->actifs()->when($sauf, fn ($query) => $query->whereKeyNot($sauf))->get();

        foreach ($joueurs as $joueur) {
            $memeNom = self::normaliser($joueur->nom) === $nom && self::normaliser($joueur->prenom) === $prenom;
            $sienne = $joueur->date_naissance?->toDateString();

            if ($memeNom && ($naissance === null || $sienne === null || $naissance === $sienne)) {
                throw ValidationException::withMessages(['nom' => $joueur->nomComplet().' figure déjà dans l’effectif. S’il s’agit d’un homonyme, indiquez les dates de naissance des deux joueurs.']);
            }

            if (filled($donnees['numero'] ?? null) && $joueur->numero !== null && $joueur->numero === (int) $donnees['numero']) {
                throw ValidationException::withMessages(['numero' => 'Le numéro '.$donnees['numero'].' est déjà porté par '.$joueur->nomComplet().'.']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private static function verifierMercenaire(Equipe $equipe, array $donnees, ?int $sauf = null): void
    {
        self::verifierDoublonEquipe($equipe, $donnees, $sauf);

        $autre = self::equipeEnLiceDeCeJoueur($equipe, $donnees['nom'], $donnees['prenom'], $donnees['date_naissance'] ?? null, $sauf);

        if ($autre) {
            throw ValidationException::withMessages(['nom' => 'Ce joueur est déjà inscrit dans l’équipe « '.$autre->nom.' », encore en lice dans ce tournoi. Il ne pourra rejoindre une autre équipe que si la sienne est disqualifiée ou éliminée.']);
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private static function nettoyer(array $donnees): array
    {
        $donnees['nom'] = trim((string) ($donnees['nom'] ?? ''));
        $donnees['prenom'] = trim((string) ($donnees['prenom'] ?? ''));

        return collect($donnees)
            ->only(['nom', 'prenom', 'poste', 'numero', 'date_naissance', 'photo'])
            ->map(fn (mixed $valeur): mixed => $valeur === '' ? null : $valeur)
            ->all();
    }
}
