<?php

namespace App\Support\Tournois;

use App\Enums\ChoixRepechage;
use App\Enums\StatutRencontre;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use Illuminate\Support\Collection;

/**
 * Qualifiés pour le tableau final (repris de Mondialito Sports : QualificationService) :
 *  1. qualifiés directs : les N premiers de chaque poule ;
 *  2. le tableau est complété à 2, 4, 8, 16 ou 32 places : les places libres vont aux suivants (rang N+1 de chaque
 *     poule, puis N+2…), départagés selon le choix du tournoi, en moyenne par match ;
 *  3. égalité parfaite à la limite : le tirage au sort conservé du tournoi tranche, et c'est expliqué ;
 *  4. choix « barrage » : les places libres reviennent aux vainqueurs des matchs de barrage (voir Barrages).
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
        $classements = self::classements($tournoi);
        $parPoule = (int) $tournoi->qualifies_par_poule;

        $places = [];
        foreach ($classements as $classement) {
            foreach (array_slice($classement['lignes'], 0, $parPoule) as $ligne) {
                $places[] = self::place($classement, $ligne, $ligne['rang'].$classement['poule']->lettre(), 'direct',
                    self::rang($ligne['rang']).' de la '.$classement['poule']->nom);
            }
        }

        $libres = max(0, (int) $tournoi->formatDuTableau()->tailleTableau - count($places));

        if ($libres > 0) {
            $places = [...$places, ...self::placesLibres($tournoi, $classements, $parPoule, $libres)];
        }

        if (count($places) < 2) {
            throw new RegleTournoiEnfreinte('Pas assez de qualifiés pour former un tableau final.');
        }

        return $places;
    }

    /**
     * Places du tableau qui ne reviennent pas aux qualifiés directs.
     */
    public static function nombreDePlacesLibres(Tournoi $tournoi): int
    {
        if (! $tournoi->format?->aDesPoules()) {
            return 0;
        }

        $parPoule = (int) $tournoi->qualifies_par_poule;
        $directs = $tournoi->poules()->withCount('equipes')->get()->sum(fn (Poule $poule): int => min($parPoule, (int) $poule->equipes_count));

        return max(0, (int) $tournoi->formatDuTableau()->tailleTableau - $directs);
    }

    /**
     * Les meilleures équipes classées juste après les qualifiés directs (rang N+1 de chaque poule, puis N+2…).
     *
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>, 2: ?string}>
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function suivants(Tournoi $tournoi, int $nombre, ChoixRepechage $choix = ChoixRepechage::MeilleursSuivants): array
    {
        return self::selectionner($tournoi, self::classements($tournoi), (int) $tournoi->qualifies_par_poule, $nombre, $choix);
    }

    /**
     * @return Collection<int, array{poule: Poule, ordre: int, lignes: list<array<string, mixed>>}>
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function classements(Tournoi $tournoi): Collection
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

        return $tournoi->poules()->get()->map(fn (Poule $poule, int $ordre): array => [
            'poule' => $poule,
            'ordre' => $ordre,
            'lignes' => Classement::dePoule($poule),
        ]);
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
            return self::vainqueursDesBarrages($tournoi, $classements, $libres);
        }

        $places = [];

        foreach (self::selectionner($tournoi, $classements, $parPoule, $libres, $choix) as $i => [$classement, $ligne, $raison]) {
            $places[] = self::place($classement, $ligne, 'R'.($i + 1), 'repeche',
                self::rang($ligne['rang']).' de la '.$classement['poule']->nom.', repêché ('.$choix->court().')'.($raison ? ' : '.$raison : ''));
        }

        return $places;
    }

    /**
     * Les vainqueurs des barrages prennent les places libres, dans l'ordre des barrages.
     *
     * @param  Collection<int, array{poule: Poule, ordre: int, lignes: list<array<string, mixed>>}>  $classements
     * @return list<array<string, mixed>>
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function vainqueursDesBarrages(Tournoi $tournoi, Collection $classements, int $libres): array
    {
        $barrages = Barrages::liste($tournoi);

        if ($barrages->isEmpty()) {
            throw new RegleTournoiEnfreinte('Les places libres se jouent en barrage : créez d’abord les matchs de barrage.');
        }

        if ($barrages->count() !== $libres) {
            throw new RegleTournoiEnfreinte('Il faut '.$libres.' barrage'.($libres > 1 ? 's' : '').' pour les places libres : supprimez les barrages et recréez-les.');
        }

        $sansVainqueur = $barrages->filter(fn (Rencontre $barrage): bool => $barrage->vainqueurId() === null)->count();

        if ($sansVainqueur > 0) {
            throw new RegleTournoiEnfreinte($sansVainqueur.' barrage'.($sansVainqueur > 1 ? 's' : '').' sans vainqueur : terminez-'.($sansVainqueur > 1 ? 'les' : 'le').' (tirs au but en cas de nul) avant de composer le tableau.');
        }

        return $barrages->values()->map(function (Rencontre $barrage, int $i) use ($classements): array {
            $vainqueur = $barrage->vainqueurId();
            $perdant = $vainqueur === (int) $barrage->equipe_domicile_id ? $barrage->equipeExterieur : $barrage->equipeDomicile;

            foreach ($classements as $classement) {
                foreach ($classement['lignes'] as $ligne) {
                    if ((int) $ligne['equipe']->id === $vainqueur) {
                        return self::place($classement, $ligne, 'R'.($i + 1), 'repeche',
                            self::rang($ligne['rang']).' de la '.$classement['poule']->nom.', vainqueur du barrage contre '.$perdant->nom);
                    }
                }
            }

            throw new RegleTournoiEnfreinte('Le vainqueur d’un barrage n’est plus dans une poule.');
        })->all();
    }

    /**
     * Rang N+1 de chaque poule d'abord, puis N+2… tant qu'il reste des places ; chaque rang trié selon le choix.
     *
     * @param  Collection<int, array{poule: Poule, ordre: int, lignes: list<array<string, mixed>>}>  $classements
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>, 2: ?string}>
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function selectionner(Tournoi $tournoi, Collection $classements, int $parPoule, int $libres, ChoixRepechage $choix): array
    {
        $retenus = [];

        for ($rang = $parPoule + 1; count($retenus) < $libres; $rang++) {
            $candidats = $classements
                ->map(fn (array $classement): ?array => isset($classement['lignes'][$rang - 1]) ? [$classement, $classement['lignes'][$rang - 1]] : null)
                ->filter()
                ->values();

            if ($candidats->isEmpty()) {
                break;
            }

            $tries = self::trierCandidats($tournoi, $choix, $candidats->all());

            foreach ($tries as $trie) {
                if (count($retenus) === $libres) {
                    break;
                }

                $retenus[] = $trie;
            }
        }

        if (count($retenus) < $libres) {
            throw new RegleTournoiEnfreinte('Pas assez d’équipes classées pour compléter le tableau final.');
        }

        return $retenus;
    }

    private static function rang(int $rang): string
    {
        return $rang === 1 ? '1er' : $rang.'e';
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
                ChoixRepechage::FairPlay => [-$moyenne('fair_play'), $moyenne('points'), $moyenne('difference_buts')],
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
