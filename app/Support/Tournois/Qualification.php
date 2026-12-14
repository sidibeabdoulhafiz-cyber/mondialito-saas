<?php

namespace App\Support\Tournois;

use App\Enums\ChoixRepechage;
use App\Enums\StatutRencontre;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Poule;
use App\Models\Tournoi;
use Illuminate\Support\Collection;

/**
 * Qualifiés pour le tableau final (repris de Mondialito Sports : QualificationService) :
 *  1. qualifiés directs : les N premiers de chaque poule ;
 *  2. le tableau est complété à 2, 4, 8, 16 ou 32 places : les places libres vont aux suivants (rang N+1 de chaque
 *     poule, puis N+2…), départagés selon le choix du tournoi, en moyenne par match ;
 *  3. égalité parfaite à la limite : le tirage au sort conservé du tournoi tranche, et c'est expliqué.
 */
final class Qualification
{
    /**
     * @return list<array{equipe_id: int, nom: string, code: string, poule: int, lettre: string, ordrePoule: int, rang: int, cle: list<float>, type: string, explication: string}>
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function calculer(Tournoi $tournoi): array
    {
        if (! $tournoi->format?->aDesPoules()) {
            throw new RegleTournoiEnfreinte('Ce tournoi se joue sans poules.');
        }

        $restants = $tournoi->rencontres()->dePoule()
            ->whereNotIn('statut', [StatutRencontre::Termine->value, StatutRencontre::Annule->value])
            ->count();

        if (! MatchsDePoule::existent($tournoi)) {
            throw new RegleTournoiEnfreinte('Les matchs de poule ne sont pas encore créés.');
        }

        if ($restants > 0) {
            throw new RegleTournoiEnfreinte('Il reste '.$restants.' match'.($restants > 1 ? 's' : '').' de poule à jouer (ou à annuler) avant de connaître les qualifiés.');
        }

        $format = $tournoi->formatDuTableau();
        $parPoule = (int) $tournoi->qualifies_par_poule;
        $classements = $tournoi->poules()->get()->map(fn (Poule $poule, int $ordre): array => [
            'poule' => $poule,
            'ordre' => $ordre,
            'lignes' => Classement::dePoule($poule),
        ]);

        $places = [];
        foreach ($classements as $classement) {
            foreach (array_slice($classement['lignes'], 0, $parPoule) as $ligne) {
                $places[] = self::place($classement, $ligne, $ligne['rang'].$classement['poule']->lettre(), 'direct',
                    ($ligne['rang'] === 1 ? '1er' : $ligne['rang'].'e').' de la '.$classement['poule']->nom);
            }
        }

        $libres = max(0, (int) $format->tailleTableau - count($places));

        if ($libres > 0) {
            $places = [...$places, ...self::placesLibres($tournoi, $classements, $parPoule, $libres)];
        }

        if (count($places) < 2) {
            throw new RegleTournoiEnfreinte('Pas assez de qualifiés pour former un tableau final.');
        }

        return $places;
    }

    /**
     * @param  Collection<int, array{poule: Poule, ordre: int, lignes: list<array<string, mixed>>}>  $classements
     * @return list<array<string, mixed>>
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function placesLibres(Tournoi $tournoi, Collection $classements, int $parPoule, int $libres): array
    {
        $choix = $tournoi->choix_repechage ?? ChoixRepechage::MeilleursSuivants;

        if ($choix === ChoixRepechage::Barrage) {
            throw new RegleTournoiEnfreinte('Les places libres de ce tournoi se jouent en barrage : cette étape arrive dans un prochain lot. En attendant, composez le tableau avec le système « libre ».');
        }

        $retenus = [];

        // Rang N+1 de chaque poule d'abord, puis N+2… tant qu'il reste des places.
        for ($rang = $parPoule + 1; count($retenus) < $libres; $rang++) {
            $candidats = $classements
                ->map(fn (array $classement): ?array => isset($classement['lignes'][$rang - 1]) ? [$classement, $classement['lignes'][$rang - 1]] : null)
                ->filter()
                ->values();

            if ($candidats->isEmpty()) {
                break;
            }

            $tries = self::trierCandidats($tournoi, $choix, $candidats->all());

            foreach ($tries as $i => [$classement, $ligne, $raison]) {
                if (count($retenus) === $libres) {
                    break;
                }

                $retenus[] = self::place($classement, $ligne, 'R'.(count($retenus) + 1), 'repeche',
                    ($rang === 1 ? '1er' : $rang.'e').' de la '.$classement['poule']->nom.', repêché ('.$choix->court().')'.($raison ? ' : '.$raison : ''));
            }
        }

        if (count($retenus) < $libres) {
            throw new RegleTournoiEnfreinte('Pas assez d’équipes classées pour compléter le tableau final.');
        }

        return $retenus;
    }

    /**
     * Trie les candidats du meilleur au moins bon selon le choix du tournoi, en moyenne par match.
     *
     * @param  list<array{0: array<string, mixed>, 1: array<string, mixed>}>  $candidats
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>, 2: ?string}>
     */
    private static function trierCandidats(Tournoi $tournoi, ChoixRepechage $choix, array $candidats): array
    {
        $ids = array_map(fn (array $candidat): int => (int) $candidat[1]['equipe']->id, $candidats);
        $tirage = (new Departage($tournoi, new Statistiques(collect(), $ids)))->ordreTirage($ids);

        $cles = [];
        foreach ($candidats as $i => [, $ligne]) {
            $moyenne = fn (string $cle): float => round($ligne[$cle] / max(1, $ligne['joues']), 4);
            $cles[$i] = match ($choix) {
                ChoixRepechage::MeilleursSuivants => [$moyenne('points'), $moyenne('difference_buts'), $moyenne('buts_marques')],
                ChoixRepechage::MeilleureAttaque => [$moyenne('buts_marques'), $moyenne('difference_buts'), $moyenne('points')],
                ChoixRepechage::MeilleureDefense => [-$moyenne('buts_encaisses'), $moyenne('points'), $moyenne('difference_buts')],
                ChoixRepechage::PlusDeVictoires => [$moyenne('victoires'), $moyenne('difference_buts'), $moyenne('buts_marques')],
                ChoixRepechage::FairPlay => [$moyenne('points'), $moyenne('difference_buts')],   // cartons : feuille de match à venir
                default => [],
            };
            $cles[$i][] = -$tirage[(int) $ligne['equipe']->id];
        }

        $ordre = array_keys($candidats);
        usort($ordre, fn (int $a, int $b): int => $cles[$b] <=> $cles[$a]);

        return array_map(function (int $i) use ($candidats, $cles, $ordre, $choix): array {
            $position = array_search($i, $ordre, true);
            $suivant = $ordre[$position + 1] ?? null;
            $egalAuSuivant = $suivant !== null && array_slice($cles[$i], 0, -1) === array_slice($cles[$suivant], 0, -1);

            return [...$candidats[$i], $choix === ChoixRepechage::Tirage || $egalAuSuivant ? 'départagé par tirage au sort' : null];
        }, $ordre);
    }

    /**
     * @param  array{poule: Poule, ordre: int}  $classement
     * @param  array<string, mixed>  $ligne
     * @return array<string, mixed>
     */
    private static function place(array $classement, array $ligne, string $code, string $type, string $explication): array
    {
        $joues = max(1, $ligne['joues']);

        return [
            'equipe_id' => (int) $ligne['equipe']->id,
            'nom' => $ligne['equipe']->nom,
            'code' => $code,
            'poule' => (int) $classement['poule']->id,
            'lettre' => $classement['poule']->lettre(),
            'ordrePoule' => $classement['ordre'],
            'rang' => $ligne['rang'],
            'cle' => [round($ligne['points'] / $joues, 4), round($ligne['difference_buts'] / $joues, 4), round($ligne['buts_marques'] / $joues, 4)],
            'type' => $type,
            'explication' => $explication,
        ];
    }
}
