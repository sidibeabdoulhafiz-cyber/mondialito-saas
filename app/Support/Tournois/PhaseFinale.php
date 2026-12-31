<?php

namespace App\Support\Tournois;

use App\Enums\Fonction;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Rencontre;
use App\Models\Tournoi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Phase finale d'un tournoi à poules (repris de Mondialito Sports : PhasesFinales, CroisementService,
 * PhaseFinaleService) :
 *  1. qualifiés ; 2. croisements du premier tour, préparés en brouillon puis publiés ;
 *  3. matchs de chaque tour ; 4. vainqueurs et tour suivant, jusqu'au champion.
 */
final class PhaseFinale
{
    /**
     * Prépare le premier tour en brouillon (invisible du public) à partir des qualifiés et du système du tournoi.
     *
     * @param  list<array{0: int, 1: int}>|null  $duelsLibres  pour le système « libre » : paires d'équipes
     * @return int nombre de matchs du premier tour
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function preparer(Tournoi $tournoi, ?array $duelsLibres = null): int
    {
        self::verifierEnCours($tournoi);

        if ($tournoi->rencontres()->duTableau()->exists()) {
            throw new RegleTournoiEnfreinte('Le tableau final existe déjà : supprimez-le d’abord pour le refaire.');
        }

        $places = Qualification::calculer($tournoi);
        $duels = self::duelsDuPremierTour($tournoi, $places, $duelsLibres);

        return DB::transaction(function () use ($tournoi, $places, $duels): int {
            $tournoi->forceFill(['qualification' => $places, 'champion_id' => null])->saveQuietly();
            self::creerLeTour($tournoi, 1, $duels, publie: false);

            return count($duels);
        });
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    public static function publier(Tournoi $tournoi): void
    {
        $brouillon = $tournoi->rencontres()->duTableau()->where('est_publie', false);

        if (! $brouillon->exists()) {
            throw new RegleTournoiEnfreinte('Aucun tableau en brouillon à publier.');
        }

        $brouillon->update(['est_publie' => true]);
    }

    public static function aUnBrouillon(Tournoi $tournoi): bool
    {
        return $tournoi->rencontres()->duTableau()->where('est_publie', false)->exists();
    }

    /**
     * Supprime toute la phase finale (les poules sont conservées), tant qu'aucun de ses matchs n'a commencé.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function supprimer(Tournoi $tournoi): void
    {
        self::verifierEnCours($tournoi);

        $commences = $tournoi->rencontres()->duTableau()->where(fn ($query) => $query
            ->whereIn('statut', [StatutRencontre::EnCours->value, StatutRencontre::Termine->value])
            ->orWhereNotNull('forfait'))->exists();

        if ($commences) {
            throw new RegleTournoiEnfreinte('Des matchs du tableau final ont été joués : remettez-les d’abord « à venir » pour supprimer le tableau.');
        }

        DB::transaction(function () use ($tournoi): void {
            $tournoi->rencontres()->duTableau()->delete();
            $tournoi->forceFill(['qualification' => null, 'champion_id' => null])->saveQuietly();
        });
    }

    /**
     * Matchs du tableau, tour par tour (le match pour la 3e place avec la finale).
     *
     * @return Collection<int, Collection<int, Rencontre>>
     */
    public static function tours(Tournoi $tournoi, bool $publiesSeulement = false): Collection
    {
        return $tournoi->rencontres()->duTableau()
            ->when($publiesSeulement, fn ($query) => $query->publies())
            ->with(['equipeDomicile', 'equipeExterieur'])
            ->orderBy('tour')->orderBy('est_petite_finale')->orderBy('ordre')
            ->get()
            ->groupBy('tour');
    }

    /**
     * « Quarts de finale », « Demi-finales », « Finale »…
     */
    public static function nomDuTour(Collection $matchs): string
    {
        return FormatDuTableau::premierTour(2 * $matchs->where('est_petite_finale', false)->count());
    }

    /**
     * Pourquoi le tour suivant ne peut pas encore être créé (null : il le peut).
     */
    public static function motifTourSuivantImpossible(Tournoi $tournoi): ?string
    {
        $tours = self::tours($tournoi);
        $dernier = $tours->last();

        if ($dernier === null) {
            return 'Le tableau final n’est pas encore préparé.';
        }

        if (self::aUnBrouillon($tournoi)) {
            return 'Publiez d’abord le tableau.';
        }

        if ($tournoi->champion_id) {
            return 'Le tournoi a son champion.';
        }

        $sansVainqueur = $dernier->filter(fn (Rencontre $rencontre): bool => $rencontre->vainqueurId() === null);

        if ($sansVainqueur->isNotEmpty()) {
            return $sansVainqueur->count().' match'.($sansVainqueur->count() > 1 ? 's' : '').' de ce tour sans vainqueur : terminez-les (tirs au but en cas de nul), ou désignez le vainqueur.';
        }

        return null;
    }

    /**
     * Vainqueurs appariés 1-2, 3-4… (ou selon le tableau défini) ; après les demies, le match pour la 3e place si
     * le tournoi le prévoit ; après la finale, le champion.
     *
     * @return string ce qui a été fait, pour l'organisateur
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function tourSuivant(Tournoi $tournoi): string
    {
        self::verifierEnCours($tournoi);

        if ($motif = self::motifTourSuivantImpossible($tournoi)) {
            throw new RegleTournoiEnfreinte($motif);
        }

        $tours = self::tours($tournoi);
        $numero = (int) $tours->keys()->last();
        $principaux = $tours->last()->where('est_petite_finale', false)->sortBy('ordre')->values();

        if ($principaux->count() === 1) {
            $tournoi->forceFill(['champion_id' => $principaux->first()->vainqueurId()])->saveQuietly();

            return 'Champion : '.$tournoi->fresh()->champion->nom.' !';
        }

        $vainqueurs = $principaux->map(fn (Rencontre $rencontre): int => $rencontre->vainqueurId())->values();
        $paires = $tournoi->systeme_croisement === SystemeCroisement::Personnalise
            ? TableauPersonnalise::pairesTour($tournoi->tableau_final, $numero - 1)
            : null;
        $paires ??= array_map(fn (int $i): array => [2 * $i + 1, 2 * $i + 2], range(0, intdiv($vainqueurs->count(), 2) - 1));

        $duels = array_map(fn (array $paire): array => [$vainqueurs[$paire[0] - 1], $vainqueurs[$paire[1] - 1]], $paires);

        DB::transaction(function () use ($tournoi, $numero, $duels, $principaux): void {
            self::creerLeTour($tournoi, $numero + 1, $duels, publie: true);

            if (count($duels) === 1 && $tournoi->petite_finale) {
                $perdants = $principaux->map(fn (Rencontre $rencontre): int => $rencontre->perdantId())->values();
                self::creerMatch($tournoi, $numero + 1, 1, 'PF', $perdants[0], $perdants[1], publie: true, petiteFinale: true);
            }
        });

        $nom = FormatDuTableau::premierTour(2 * count($duels));

        return $nom.match (true) {
            count($duels) === 1 => ' créée.',
            str_starts_with($nom, 'Demi') => ' créées.',
            default => ' créés.',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $places
     * @param  list<array{0: int, 1: int}>|null  $duelsLibres
     * @return list<array{0: int, 1: int}>
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function duelsDuPremierTour(Tournoi $tournoi, array $places, ?array $duelsLibres): array
    {
        $systeme = $tournoi->systeme_croisement ?? SystemeCroisement::Rotation;
        $ids = array_column($places, 'equipe_id');

        if ($systeme === SystemeCroisement::Libre) {
            $duels = array_values(array_map(fn (array $duel): array => [(int) $duel[0], (int) $duel[1]], $duelsLibres ?? []));
            $utilises = array_merge(...array_map(fn (array $duel): array => $duel, $duels ?: [[]]));
            sort($utilises);
            $attendus = $ids;
            sort($attendus);

            if ($utilises !== $attendus) {
                throw new RegleTournoiEnfreinte('Chaque qualifié doit figurer dans un seul duel, et toutes les équipes du tableau doivent être placées.');
            }

            return $duels;
        }

        if ($systeme === SystemeCroisement::Personnalise) {
            $parCode = array_column($places, 'equipe_id', 'code');
            $duels = TableauPersonnalise::duels(TableauPersonnalise::config($tournoi->tableau_final)['premier']);

            return array_map(function (array $duel) use ($parCode): array {
                foreach ($duel as $code) {
                    if (! isset($parCode[$code])) {
                        throw new RegleTournoiEnfreinte('Le tableau défini cite « '.TableauPersonnalise::libellePlace($code).' », qui n’est pas qualifié.');
                    }
                }

                return [$parCode[$duel[0]], $parCode[$duel[1]]];
            }, $duels);
        }

        $abstraites = array_map(fn (array $place): array => [
            'id' => $place['equipe_id'],
            'poule' => $place['poule'],
            'ordrePoule' => $place['ordrePoule'],
            'rang' => $place['rang'],
            'cle' => $place['cle'],
        ], $places);

        return (new SystemesCroisement)->paires($systeme, $abstraites);
    }

    /**
     * @param  list<array{0: int, 1: int}>  $duels
     */
    private static function creerLeTour(Tournoi $tournoi, int $tour, array $duels, bool $publie): void
    {
        foreach ($duels as $i => [$domicile, $exterieur]) {
            self::creerMatch($tournoi, $tour, $i + 1, TableauPersonnalise::libelleMatch(count($duels), $i + 1), $domicile, $exterieur, $publie);
        }
    }

    private static function creerMatch(Tournoi $tournoi, int $tour, int $ordre, string $numero, int $domicile, int $exterieur, bool $publie, bool $petiteFinale = false): void
    {
        $rencontre = new Rencontre;
        $rencontre->tournoi()->associate($tournoi);
        $rencontre->forceFill([
            'phase' => Rencontre::PHASE_TABLEAU,
            'tour' => $tour,
            'ordre' => $ordre,
            'numero' => $numero,
            'equipe_domicile_id' => $domicile,
            'equipe_exterieur_id' => $exterieur,
            'est_publie' => $publie,
            'est_petite_finale' => $petiteFinale,
        ]);
        $rencontre->save();
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    private static function verifierEnCours(Tournoi $tournoi): void
    {
        $tournoi->organisation->exigerLaFonction(Fonction::PhaseFinale);

        if ($tournoi->statut !== StatutTournoi::EnCours) {
            throw new RegleTournoiEnfreinte('La phase finale se prépare pendant le tournoi (statut « En cours »).');
        }
    }
}
