<?php

namespace App\Support\Tournois;

use App\Enums\StatutRencontre;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\But;
use App\Models\Carton;
use App\Models\EvenementRencontre;
use App\Models\Joueur;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Feuille de match (repris de Mondialito Sports : FeuilleMatchService) : buts et cartons des joueurs des deux équipes.
 *
 * - Le score suit les buts (un « contre son camp » compte pour l'adversaire) ; le classement suit le score.
 * - Pas de doublon : chaque saisie porte un identifiant unique, la même saisie reçue deux fois n'est comptée qu'une fois.
 * - Rien n'est effacé : un but ou un carton est annulé, avec un motif une fois le match terminé ; tout va au journal.
 * - Validation officielle par l'administration : la feuille est alors verrouillée, jusqu'à sa réouverture motivée.
 */
final class FeuilleDeMatch
{
    public const MINUTE_MAX = 130;

    public static function peutSaisir(?User $user, Rencontre $rencontre): bool
    {
        return Resultats::peutGerer($user, $rencontre) && $rencontre->est_publie;
    }

    public static function peutValider(?User $user, Rencontre $rencontre): bool
    {
        return ($user ? $rencontre->tournoi->organisation->roleDe($user)?->peutAdministrer() : false) ?? false;
    }

    public static function estValidee(Rencontre $rencontre): bool
    {
        return $rencontre->feuille_validee_at !== null;
    }

    /**
     * Un numéro négatif est celui de l'équipe, quand le buteur n'est pas connu ou pas enregistré.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function ajouterBut(Rencontre $rencontre, int $joueurId, ?int $minute, TypeBut $type = TypeBut::Normal, ?string $uuid = null): But
    {
        self::verifierSaisie($rencontre, $minute);
        $joueur = $joueurId < 0 ? self::buteurInconnu($rencontre, -$joueurId) : self::joueurDuMatch($rencontre, $joueurId);

        return DB::transaction(function () use ($rencontre, $joueur, $minute, $type, $uuid): But {
            if ($uuid && ($deja = But::withoutGlobalScope('valide')->where('uuid', $uuid)->first())) {
                return $deja;
            }

            $but = self::nouveau(new But, $rencontre, $joueur, $minute, $type->value, $uuid);
            $but->save();

            EvenementRencontre::noter($rencontre, 'but', ['equipe_id' => $joueur->equipe_id, 'joueur_id' => $joueur->id, 'minute' => $minute,
                'details' => ($joueur->inconnu ? 'Buteur inconnu ('.$joueur->equipe->nom.')' : $joueur->nomComplet()).($type === TypeBut::Normal ? '' : ' ('.mb_strtolower($type->getLabel()).')')]);
            self::recalculerScore($rencontre);

            return $but;
        });
    }

    /**
     * Un joueur exclu ne reçoit plus de carton ; le deuxième jaune suit un premier jaune.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function ajouterCarton(Rencontre $rencontre, int $joueurId, ?int $minute, TypeCarton $type, ?string $raison = null, ?string $uuid = null): Carton
    {
        self::verifierSaisie($rencontre, $minute);
        $joueur = self::joueurDuMatch($rencontre, $joueurId);

        return DB::transaction(function () use ($rencontre, $joueur, $minute, $type, $raison, $uuid): Carton {
            if ($uuid && ($deja = Carton::withoutGlobalScope('valide')->where('uuid', $uuid)->first())) {
                return $deja;
            }

            $cartons = Carton::query()->where('rencontre_id', $rencontre->id)->where('joueur_id', $joueur->id)->get();

            if ($cartons->contains(fn (Carton $carton): bool => $carton->type->exclut())) {
                throw new RegleTournoiEnfreinte($joueur->nomComplet().' est déjà exclu de ce match.');
            }

            $aUnJaune = $cartons->contains('type', TypeCarton::Jaune);

            if ($type === TypeCarton::Jaune && $aUnJaune) {
                throw new RegleTournoiEnfreinte($joueur->nomComplet().' a déjà un carton jaune : choisissez « Deuxième jaune ».');
            }

            if ($type === TypeCarton::DeuxiemeJaune && ! $aUnJaune) {
                throw new RegleTournoiEnfreinte($joueur->nomComplet().' n’a pas encore de carton jaune dans ce match.');
            }

            $carton = self::nouveau(new Carton, $rencontre, $joueur, $minute, $type->value, $uuid);
            $carton->raison = filled($raison) ? mb_substr(trim($raison), 0, 200) : null;
            $carton->save();

            EvenementRencontre::noter($rencontre, 'carton', ['equipe_id' => $joueur->equipe_id, 'joueur_id' => $joueur->id, 'minute' => $minute,
                'details' => $type->getLabel().' : '.$joueur->nomComplet().($carton->raison ? ' · '.$carton->raison : '')]);

            return $carton;
        });
    }

    /**
     * Remplacement : deux joueurs différents de la même équipe ; le joueur qui entre ne doit pas être suspendu.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function remplacement(Rencontre $rencontre, int $sortantId, int $entrantId, ?int $minute, ?string $uuid = null): EvenementRencontre
    {
        self::verifierSaisie($rencontre, $minute);
        $sortant = self::joueurDuMatch($rencontre, $sortantId);
        $entrant = self::joueurDuMatch($rencontre, $entrantId);

        if ($sortant->id === $entrant->id || $sortant->equipe_id !== $entrant->equipe_id) {
            throw new RegleTournoiEnfreinte('Le joueur qui entre doit être un autre joueur de la même équipe.');
        }

        if ($uuid && ($deja = EvenementRencontre::query()->where('uuid', $uuid)->first())) {
            return $deja;
        }

        return EvenementRencontre::noter($rencontre, 'remplacement', ['equipe_id' => $sortant->equipe_id, 'joueur_id' => $sortant->id,
            'joueur_entrant_id' => $entrant->id, 'minute' => $minute, 'uuid' => $uuid,
            'details' => $entrant->nomComplet().' remplace '.$sortant->nomComplet()]);
    }

    /**
     * Incident (bagarre, blessure, envahissement, retard…) : un texte libre au journal.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function incident(Rencontre $rencontre, string $details, ?int $minute, ?int $equipeId = null, ?string $uuid = null): EvenementRencontre
    {
        Resultats::verifierModifiable($rencontre);
        $details = trim($details);

        if (mb_strlen($details) < 3) {
            throw new RegleTournoiEnfreinte('Décrivez l’incident.');
        }

        if ($minute !== null && ($minute < 0 || $minute > self::MINUTE_MAX)) {
            throw new RegleTournoiEnfreinte('La minute va de 0 à '.self::MINUTE_MAX.'.');
        }

        if ($uuid && ($deja = EvenementRencontre::query()->where('uuid', $uuid)->first())) {
            return $deja;
        }

        $equipeId = in_array($equipeId, [(int) $rencontre->equipe_domicile_id, (int) $rencontre->equipe_exterieur_id], true) ? $equipeId : null;

        return EvenementRencontre::noter($rencontre, 'incident', ['equipe_id' => $equipeId, 'minute' => $minute, 'details' => $details, 'uuid' => $uuid]);
    }

    /**
     * Annule un remplacement ou un incident : la ligne reste au journal, marquée annulée, avec la correction.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function annulerEvenement(EvenementRencontre $evenement, ?string $motif = null): void
    {
        if (! in_array($evenement->type, ['remplacement', 'incident'], true) || $evenement->annule_at) {
            throw new RegleTournoiEnfreinte('Seul un remplacement ou un incident en vigueur s’annule ici.');
        }

        $rencontre = $evenement->rencontre()->firstOrFail();
        Resultats::verifierModifiable($rencontre);
        $motif = filled($motif) ? mb_substr(trim($motif), 0, 250) : null;

        if ($rencontre->statut === StatutRencontre::Termine && ! $motif) {
            throw new RegleTournoiEnfreinte('Match terminé : indiquez le motif de la correction.');
        }

        DB::transaction(function () use ($evenement, $rencontre, $motif): void {
            $evenement->forceFill(['annule_at' => now()])->save();
            EvenementRencontre::noter($rencontre, 'correction', ['equipe_id' => $evenement->equipe_id, 'minute' => $evenement->minute,
                'details' => $evenement->libelle().' annulé : '.$evenement->details, 'motif' => $motif ?? 'Erreur de saisie']);
        });
    }

    /**
     * Annule un but ou un carton (jamais d'effacement) : le motif est obligatoire une fois le match terminé.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function annuler(But|Carton $saisie, ?string $motif = null): void
    {
        $rencontre = $saisie->rencontre()->firstOrFail();
        Resultats::verifierModifiable($rencontre);
        $motif = filled($motif) ? mb_substr(trim($motif), 0, 250) : null;

        if ($rencontre->statut === StatutRencontre::Termine && ! $motif) {
            throw new RegleTournoiEnfreinte('Match terminé : indiquez le motif de la correction.');
        }

        DB::transaction(function () use ($saisie, $rencontre, $motif): void {
            $saisie->forceFill([
                'annule_at' => now(),
                'annule_par_id' => auth()->id(),
                'motif_annulation' => $motif ?? 'Erreur de saisie',
            ])->save();

            EvenementRencontre::noter($rencontre, 'correction', ['equipe_id' => $saisie->equipe_id, 'joueur_id' => $saisie->joueur_id,
                'minute' => $saisie->minute, 'details' => ($saisie instanceof But ? 'But' : $saisie->type->getLabel()).' de '.($saisie->joueur->inconnu ? 'Buteur inconnu' : $saisie->joueur->nomComplet()).' annulé',
                'motif' => $motif ?? 'Erreur de saisie']);

            if ($saisie instanceof But) {
                self::recalculerScore($rencontre);
            }
        });
    }

    /**
     * Validation officielle (administration) : le match doit être terminé ; la feuille est ensuite verrouillée.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function valider(Rencontre $rencontre, ?string $rapport = null): void
    {
        if ($rencontre->statut !== StatutRencontre::Termine) {
            throw new RegleTournoiEnfreinte('Le match doit être terminé avant la validation de la feuille.');
        }

        if (self::estValidee($rencontre)) {
            throw new RegleTournoiEnfreinte('Cette feuille est déjà validée.');
        }

        DB::transaction(function () use ($rencontre, $rapport): void {
            PriseDeMain::liberer($rencontre);
            $rencontre->forceFill([
                'feuille_validee_at' => now(),
                'feuille_validee_par_id' => auth()->id(),
                'rapport' => filled($rapport) ? mb_substr(trim($rapport), 0, 5000) : $rencontre->rapport,
            ])->save();

            EvenementRencontre::noter($rencontre, 'validation', ['details' => $rencontre->score()]);
        });
    }

    /**
     * Réouverture motivée d'une feuille validée, pour la corriger.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function rouvrir(Rencontre $rencontre, ?string $motif): void
    {
        if (! self::estValidee($rencontre)) {
            throw new RegleTournoiEnfreinte('Cette feuille n’est pas validée.');
        }

        if (mb_strlen(trim((string) $motif)) < 5) {
            throw new RegleTournoiEnfreinte('Indiquez le motif de la réouverture.');
        }

        DB::transaction(function () use ($rencontre, $motif): void {
            $rencontre->forceFill(['feuille_validee_at' => null, 'feuille_validee_par_id' => null])->save();
            EvenementRencontre::noter($rencontre, 'reouverture', ['motif' => trim((string) $motif)]);
        });
    }

    /**
     * Score donné par les buts inscrits, ou null s'il n'y en a aucun.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function scoreDesButs(Rencontre $rencontre): ?array
    {
        $buts = But::query()->where('rencontre_id', $rencontre->id)->get(['equipe_id', 'type']);

        if ($buts->isEmpty()) {
            return null;
        }

        $domicile = $buts->filter(fn (But $but): bool => self::comptePour($but, $rencontre) === (int) $rencontre->equipe_domicile_id)->count();

        return [$domicile, $buts->count() - $domicile];
    }

    /**
     * Équipe à qui le but profite : un « contre son camp » compte pour l'adversaire.
     */
    public static function comptePour(But $but, ?Rencontre $rencontre = null): int
    {
        $rencontre ??= $but->rencontre;
        $adversaire = (int) $but->equipe_id === (int) $rencontre->equipe_domicile_id ? (int) $rencontre->equipe_exterieur_id : (int) $rencontre->equipe_domicile_id;

        return $but->type === TypeBut::ContreSonCamp ? $adversaire : (int) $but->equipe_id;
    }

    public static function aDesSaisies(Rencontre $rencontre): bool
    {
        return But::query()->where('rencontre_id', $rencontre->id)->exists()
            || Carton::query()->where('rencontre_id', $rencontre->id)->exists();
    }

    /**
     * Joueurs actifs et non suspendus des deux équipes, pour les listes de saisie : [nom de l'équipe => [id => « 10 · Nom »]].
     *
     * @return array<string, array<int, string>>
     */
    public static function joueursDuMatch(Rencontre $rencontre): array
    {
        $options = [];
        $suspendus = Suspensions::pour($rencontre)->keys()->all();

        foreach ([$rencontre->equipeDomicile, $rencontre->equipeExterieur] as $equipe) {
            $options[$equipe->nom] = $equipe->joueurs()->actifs()->whereNotIn('id', $suspendus)->orderBy('numero')->orderBy('nom')->get()
                ->mapWithKeys(fn (Joueur $joueur): array => [$joueur->id => ($joueur->numero !== null ? $joueur->numero.' · ' : '').$joueur->nomComplet()])
                ->all();
        }

        return $options;
    }

    /**
     * Pour un but : les joueurs, puis « Buteur inconnu » dans chaque équipe. Un effectif vide ne bloque pas la saisie.
     *
     * @return array<string, array<int, string>>
     */
    public static function buteursPossibles(Rencontre $rencontre): array
    {
        $options = self::joueursDuMatch($rencontre);

        foreach ([$rencontre->equipeDomicile, $rencontre->equipeExterieur] as $equipe) {
            $options[$equipe->nom][-$equipe->id] = 'Buteur inconnu ('.$equipe->nom.')';
        }

        return $options;
    }

    private static function buteurInconnu(Rencontre $rencontre, int $equipeId): Joueur
    {
        $equipe = collect([$rencontre->equipeDomicile, $rencontre->equipeExterieur])->firstWhere('id', $equipeId);

        if (! $equipe) {
            throw new RegleTournoiEnfreinte('Cette équipe ne joue pas ce match.');
        }

        return EditionsPassees::joueurInconnu($equipe);
    }

    /**
     * Meilleurs buteurs des matchs publiés du tournoi (les « contre son camp » ne comptent pas).
     *
     * @return Collection<int, array{joueur: Joueur, buts: int}>
     */
    public static function meilleursButeurs(Tournoi $tournoi, int $limite = 10): Collection
    {
        $totaux = But::query()
            ->whereIn('rencontre_id', $tournoi->rencontres()->publies()->select('id'))
            ->where('type', '!=', TypeBut::ContreSonCamp->value)
            ->whereNotIn('joueur_id', Joueur::query()->where('inconnu', true)->select('id'))
            ->selectRaw('joueur_id, count(*) as total')
            ->groupBy('joueur_id')
            ->orderByDesc('total')
            ->limit($limite)
            ->pluck('total', 'joueur_id');

        $joueurs = Joueur::query()->with(['equipe', 'sportif'])->whereIn('id', $totaux->keys())->get()->keyBy('id');

        return $totaux->map(fn (int $total, int $id): array => ['joueur' => $joueurs[$id], 'buts' => $total])->values();
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    private static function verifierSaisie(Rencontre $rencontre, ?int $minute): void
    {
        Resultats::verifierModifiable($rencontre);

        if ($rencontre->forfait) {
            throw new RegleTournoiEnfreinte('Match perdu par forfait : il n’y a pas de feuille de match à remplir.');
        }

        if (! $rencontre->statut->aCommence()) {
            throw new RegleTournoiEnfreinte('Donnez d’abord le coup d’envoi : buts et cartons se saisissent pendant ou après le match.');
        }

        if ($minute !== null && ($minute < 0 || $minute > self::MINUTE_MAX)) {
            throw new RegleTournoiEnfreinte('La minute va de 0 à '.self::MINUTE_MAX.'.');
        }
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    private static function joueurDuMatch(Rencontre $rencontre, int $joueurId): Joueur
    {
        $joueur = Joueur::query()->actifs()
            ->whereIn('equipe_id', [$rencontre->equipe_domicile_id, $rencontre->equipe_exterieur_id])
            ->find($joueurId);

        if (! $joueur) {
            throw new RegleTournoiEnfreinte('Ce joueur ne fait partie d’aucune des deux équipes du match.');
        }

        if ($raison = Suspensions::raison($rencontre, $joueur->id)) {
            throw new RegleTournoiEnfreinte($joueur->nomComplet().' est suspendu pour ce match ('.$raison.').');
        }

        return $joueur;
    }

    /**
     * @template T of But|Carton
     *
     * @param  T  $saisie
     * @return T
     */
    private static function nouveau(Model $saisie, Rencontre $rencontre, Joueur $joueur, ?int $minute, string $type, ?string $uuid): Model
    {
        $saisie->rencontre()->associate($rencontre);
        $saisie->forceFill([
            'joueur_id' => $joueur->id,
            'equipe_id' => $joueur->equipe_id,
            'type' => $type,
            'minute' => $minute,
            'uuid' => $uuid ?: (string) Str::uuid(),
            'auteur_id' => auth()->id(),
        ]);

        return $saisie;
    }

    /**
     * Le score suit les buts ; un nul garde ses tirs au but, un vainqueur net efface ceux-ci.
     */
    private static function recalculerScore(Rencontre $rencontre): void
    {
        [$domicile, $exterieur] = self::scoreDesButs($rencontre) ?? [0, 0];
        $nul = $domicile === $exterieur;

        $rencontre->forceFill([
            'score_domicile' => $domicile,
            'score_exterieur' => $exterieur,
            'tab_domicile' => $nul ? $rencontre->tab_domicile : null,
            'tab_exterieur' => $nul ? $rencontre->tab_exterieur : null,
            'vainqueur_designe_id' => $nul ? $rencontre->vainqueur_designe_id : null,
        ])->save();
    }
}
