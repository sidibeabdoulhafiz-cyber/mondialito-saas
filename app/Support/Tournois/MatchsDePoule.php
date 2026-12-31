<?php

namespace App\Support\Tournois;

use App\Enums\Fonction;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Equipe;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use Illuminate\Support\Facades\DB;

/**
 * Matchs de poule (repris de Mondialito Sports : GenerateurMatchsService) : dans chaque poule, chaque équipe
 * rencontre une fois chacune des autres, soit n(n-1)/2 matchs, numérotés M01, M02…
 *
 * Amélioration : les matchs sont rangés par journée (méthode du tourniquet), pour qu'une équipe ne joue
 * qu'une fois par journée, et chaque équipe reçoit à son tour.
 */
class MatchsDePoule
{
    /**
     * @return int nombre de matchs créés
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function generer(Tournoi $tournoi): int
    {
        self::verifierModifiable($tournoi);

        $poules = $tournoi->poules()->with('equipes')->get();

        if ($poules->isEmpty() || ! $tournoi->tirageFait()) {
            throw new RegleTournoiEnfreinte('Faites d’abord le tirage des poules.');
        }

        $insuffisantes = $poules->filter(fn (Poule $poule): bool => $poule->equipes->count() < 2)->pluck('nom');

        if ($insuffisantes->isNotEmpty()) {
            throw new RegleTournoiEnfreinte('Poule(s) insuffisante(s) : '.$insuffisantes->implode(', ').'. Il faut au moins 2 équipes par poule.');
        }

        return DB::transaction(function () use ($tournoi, $poules): int {
            $tournoi->rencontres()->dePoule()->delete();

            $parJournee = [];
            foreach ($poules as $poule) {
                foreach (self::tourniquet($poule->equipes->all()) as $journee => $duels) {
                    foreach ($duels as $duel) {
                        $parJournee[$journee][] = [$poule, ...$duel];
                    }
                }
            }

            ksort($parJournee);
            $numero = 0;

            foreach ($parJournee as $journee => $duels) {
                foreach ($duels as [$poule, $domicile, $exterieur]) {
                    $rencontre = new Rencontre;
                    $rencontre->tournoi()->associate($tournoi);
                    $rencontre->poule()->associate($poule);
                    $rencontre->equipeDomicile()->associate($domicile);
                    $rencontre->equipeExterieur()->associate($exterieur);
                    $rencontre->journee = $journee;
                    $rencontre->numero = 'M'.str_pad((string) ++$numero, 2, '0', STR_PAD_LEFT);
                    $rencontre->save();
                }
            }

            return $numero;
        });
    }

    /**
     * Supprime les matchs de poule tant qu'aucun n'a commencé (pour refaire les poules).
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function supprimer(Tournoi $tournoi): void
    {
        self::verifierModifiable($tournoi);

        $tournoi->rencontres()->dePoule()->delete();
    }

    public static function existent(Tournoi $tournoi): bool
    {
        return $tournoi->rencontres()->dePoule()->exists();
    }

    public static function ontCommence(Tournoi $tournoi): bool
    {
        return $tournoi->rencontres()->dePoule()->where(fn ($query) => $query
            ->whereIn('statut', ['en_cours', 'termine'])
            ->orWhereNotNull('forfait'))->exists();
    }

    /**
     * Méthode du tourniquet : une équipe fixe, les autres tournent ; avec un nombre impair, une équipe est
     * au repos à chaque journée.
     *
     * @param  list<Equipe>  $equipes
     * @return array<int, list<array{0: Equipe, 1: Equipe}>> journée => duels (domicile, extérieur)
     */
    public static function tourniquet(array $equipes): array
    {
        if (count($equipes) % 2 === 1) {
            $equipes[] = null;   // repos
        }

        $n = count($equipes);
        $journees = [];

        for ($tour = 0; $tour < $n - 1; $tour++) {
            for ($i = 0; $i < $n / 2; $i++) {
                $a = $equipes[$i];
                $b = $equipes[$n - 1 - $i];

                if ($a !== null && $b !== null) {
                    // Alternance domicile / extérieur d'une journée à l'autre
                    $journees[$tour + 1][] = ($tour + $i) % 2 === 0 ? [$a, $b] : [$b, $a];
                }
            }

            // La première équipe reste fixe, les autres tournent d'un cran.
            $dernier = array_pop($equipes);
            array_splice($equipes, 1, 0, [$dernier]);
        }

        return $journees;
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    private static function verifierModifiable(Tournoi $tournoi): void
    {
        $tournoi->organisation->exigerLaFonction(Fonction::TirageEtPoules);

        if (! $tournoi->format?->aDesPoules()) {
            throw new RegleTournoiEnfreinte('Ce tournoi se joue sans poules.');
        }

        if (in_array($tournoi->statut, [StatutTournoi::Brouillon, StatutTournoi::Termine, StatutTournoi::Annule], true)) {
            throw new RegleTournoiEnfreinte('Les matchs de poule se préparent quand les inscriptions sont ouvertes ou le tournoi en cours.');
        }

        if (self::ontCommence($tournoi)) {
            throw new RegleTournoiEnfreinte('Des matchs de poule ont déjà été joués : ils ne peuvent plus être refaits.');
        }
    }
}
