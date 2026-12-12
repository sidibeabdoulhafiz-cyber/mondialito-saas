<?php

namespace App\Support\Tournois;

use App\Enums\ChoixRepechage;
use App\Enums\SystemeCroisement;
use App\Models\Tournoi;

/**
 * Données du schéma « Comment se joue le tournoi », avant le premier match : des poules prévues jusqu'au champion,
 * selon les règles du tournoi. Le tableau final est un exemple numéroté (1er A contre 2e B…) ; les affiches exactes
 * sont fixées après les poules, mais le nombre de places et de tours ne change pas.
 * Repris de Mondialito Sports (App\Support\SchemaTournoi) ; la version « en direct » viendra avec les poules et les matchs.
 */
final class SchemaTournoi
{
    /**
     * @return array{poules: list<array{nom: string, lettre: string, equipes: int}>, parQualifies: int, directs: int, places: int, libres: int, repechage: ChoixRepechage, croisement: SystemeCroisement, tours: list<array{nom: string, matchs: list<array<string, mixed>>}>, nbMatchsFinale: int, premierTour: string, equipesMax: int}
     */
    public static function poules(Tournoi $tournoi): array
    {
        $parQualifies = max(1, (int) ($tournoi->qualifies_par_poule ?: 2));
        $poules = self::poulesPrevues($tournoi);
        $directs = array_sum(array_map(fn (array $poule): int => min($parQualifies, $poule['equipes']), $poules));
        $places = self::placesPour(max(2, $directs));
        $directs = min($directs, $places);
        $libres = $places - $directs;
        $croisement = $tournoi->systeme_croisement ?? SystemeCroisement::Rotation;
        $config = TableauPersonnalise::config($tournoi->tableau_final);

        $tours = $croisement === SystemeCroisement::Personnalise && TableauPersonnalise::duels($config['premier']) !== []
            ? self::toursPersonnalises($tournoi->tableau_final)
            : self::tours($places, self::premierTour($croisement, self::graines($poules, $parQualifies, $libres, $places)));

        return [
            'poules' => $poules,
            'parQualifies' => $parQualifies,
            'directs' => $directs,
            'places' => $places,
            'libres' => $libres,
            'repechage' => $tournoi->choix_repechage ?? ChoixRepechage::MeilleursSuivants,
            'croisement' => $croisement,
            'tours' => $tours,
            'nbMatchsFinale' => array_sum(array_map(fn (array $tour): int => count($tour['matchs']), $tours)),
            'premierTour' => FormatDuTableau::premierTour($places),
            'equipesMax' => array_sum(array_column($poules, 'equipes')),
        ];
    }

    /**
     * Taille du tableau final pour n qualifiés directs : la plus petite parmi 2, 4, 8, 16, 32 qui les contient.
     */
    public static function placesPour(int $qualifies): int
    {
        foreach (FormatDuTableau::TAILLES_TABLEAU as $taille) {
            if ($qualifies <= $taille) {
                return $taille;
            }
        }

        return 32;
    }

    public static function ordinal(int $rang): string
    {
        return $rang === 1 ? '1er' : $rang.'e';
    }

    /**
     * « Finale », « 2e demi-finale », « 3e quart de finale »… selon le nombre de matchs du tour.
     */
    public static function nomMatch(int $nombreMatchs, int $rang): string
    {
        $ordinal = fn (bool $feminin): string => $rang === 1 ? ($feminin ? '1re' : '1er') : $rang.'e';

        return match (true) {
            $nombreMatchs <= 1 => 'Finale',
            $nombreMatchs <= 2 => $ordinal(true).' demi-finale',
            $nombreMatchs <= 4 => $ordinal(false).' quart de finale',
            $nombreMatchs <= 8 => $ordinal(false).' huitième de finale',
            default => $ordinal(false).' seizième de finale',
        };
    }

    /**
     * Tableau défini par l'organisation : QF1 « 1er A – 2e B »…, puis « Vainqueur QF1 » contre « Vainqueur QF3 »…
     * $noms (code => nom d'équipe) remplacera « 1er A » quand les qualifiés seront connus.
     *
     * @param  array<string, mixed>|null  $tableau
     * @param  array<string, string>  $noms
     * @return list<array{nom: string, matchs: list<array<string, mixed>>}>
     */
    public static function toursPersonnalises(?array $tableau, array $noms = []): array
    {
        $config = TableauPersonnalise::config($tableau);
        $duels = TableauPersonnalise::duels($config['premier']);
        $nomsTours = [16 => 'Seizièmes de finale', 8 => 'Huitièmes de finale', 4 => 'Quarts de finale', 2 => 'Demi-finales', 1 => 'Finale'];
        $numero = 0;
        $nombre = count($duels);
        $matchs = [];

        foreach ($duels as $i => [$a, $b]) {
            $matchs[] = [
                'numero' => ++$numero,
                'libelle' => TableauPersonnalise::libelleMatch($nombre, $i + 1),
                'a' => $noms[$a] ?? TableauPersonnalise::libellePlace($a),
                'b' => $noms[$b] ?? TableauPersonnalise::libellePlace($b),
                'repecheA' => str_starts_with($a, 'R'),
                'repecheB' => str_starts_with($b, 'R'),
            ];
        }

        $tours = [['nom' => $nomsTours[$nombre] ?? 'Premier tour', 'matchs' => $matchs]];
        $index = 0;

        while ($nombre > 1) {
            $paires = TableauPersonnalise::pairesTour($tableau, $index)
                ?? array_map(fn (int $i): array => [2 * $i + 1, 2 * $i + 2], range(0, intdiv($nombre, 2) - 1));
            $precedent = $nombre;
            $nombre = count($paires);
            $matchs = [];

            foreach ($paires as $i => [$x, $y]) {
                $matchs[] = [
                    'numero' => ++$numero,
                    'libelle' => TableauPersonnalise::libelleMatch($nombre, $i + 1),
                    'a' => 'Vainqueur '.TableauPersonnalise::libelleMatch($precedent, $x),
                    'b' => 'Vainqueur '.TableauPersonnalise::libelleMatch($precedent, $y),
                    'repecheA' => false,
                    'repecheB' => false,
                ];
            }

            $tours[] = ['nom' => $nomsTours[$nombre] ?? 'Tour', 'matchs' => $matchs];
            $index++;

            if ($nombre === $precedent || $nombre === 0) {
                break;
            }
        }

        return $tours;
    }

    /**
     * Poules prévues par le format (max_equipes / equipes_par_poule). Les vraies poules les remplaceront au lot des poules.
     *
     * @return list<array{nom: string, lettre: string, equipes: int}>
     */
    private static function poulesPrevues(Tournoi $tournoi): array
    {
        $parPoule = max(2, (int) ($tournoi->equipes_par_poule ?: 4));
        $total = max($parPoule, (int) ($tournoi->max_equipes ?: $parPoule));
        $liste = [];

        for ($i = 0; $i < (int) ceil($total / $parPoule); $i++) {
            $lettre = chr(65 + $i);
            $liste[] = ['nom' => 'Poule '.$lettre, 'lettre' => $lettre, 'equipes' => min($parPoule, $total - $i * $parPoule)];
        }

        return $liste;
    }

    /**
     * Places du tableau : 1ers, puis 2es…, puis les places libres (« Repêché »).
     *
     * @param  list<array{nom: string, lettre: string, equipes: int}>  $poules
     * @return list<array{libelle: string, poule: ?string, ordrePoule: int, rang: int, repeche: bool}>
     */
    private static function graines(array $poules, int $parQualifies, int $libres, int $places): array
    {
        $graines = [];

        for ($rang = 1; $rang <= $parQualifies; $rang++) {
            foreach ($poules as $ordre => $poule) {
                if ($rang <= $poule['equipes']) {
                    $graines[] = ['libelle' => self::ordinal($rang).' '.$poule['lettre'], 'poule' => $poule['lettre'], 'ordrePoule' => $ordre, 'rang' => $rang, 'repeche' => false];
                }
            }
        }

        $graines = array_slice($graines, 0, $places - $libres);

        for ($i = 1; $i <= $libres; $i++) {
            $graines[] = ['libelle' => 'Repêché '.$i, 'poule' => null, 'ordrePoule' => 99 + $i, 'rang' => $parQualifies + 1, 'repeche' => true];
        }

        return $graines;
    }

    /**
     * Duels du premier tour selon le système d'affrontement (mêmes règles que pour les vrais qualifiés).
     * Système avec tirage ou choix : les adversaires sont indiqués comme tels.
     *
     * @param  list<array{libelle: string, poule: ?string, ordrePoule: int, rang: int, repeche: bool}>  $graines
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    private static function premierTour(SystemeCroisement $systeme, array $graines): array
    {
        $vide = fn (string $libelle): array => ['libelle' => $libelle, 'repeche' => false, 'poule' => null];

        if (in_array($systeme, [SystemeCroisement::Libre, SystemeCroisement::Personnalise], true)) {
            return array_fill(0, intdiv(count($graines), 2), [$vide('Fixé par l’organisation'), $vide('Fixé par l’organisation')]);
        }

        if ($systeme === SystemeCroisement::Tirage) {
            return array_fill(0, intdiv(count($graines), 2), [$vide('Tiré au sort'), $vide('Tiré au sort')]);
        }

        $places = array_map(
            fn (array $graine, int $i): array => ['id' => $i, 'poule' => $graine['poule'], 'ordrePoule' => $graine['ordrePoule'], 'rang' => $graine['rang'], 'cle' => [0, 0, 0]],
            $graines,
            array_keys($graines),
        );
        $duels = array_map(
            fn (array $duel): array => [$graines[$duel[0]], $graines[$duel[1]]],
            (new SystemesCroisement)->paires($systeme, $places, 1),
        );

        if ($systeme === SystemeCroisement::TetesDeSerie) {
            $duels = array_map(fn (array $duel): array => [$duel[0], $vide('Adversaire tiré au sort')], $duels);
        }

        return $duels;
    }

    /**
     * Tours du tableau final : ensuite « Vainqueur 1er quart » contre « Vainqueur 2e quart »…
     *
     * @param  list<array{0: array<string, mixed>, 1: array<string, mixed>}>  $duels
     * @return list<array{nom: string, matchs: list<array<string, mixed>>}>
     */
    private static function tours(int $places, array $duels): array
    {
        $noms = [16 => 'Seizièmes de finale', 8 => 'Huitièmes de finale', 4 => 'Quarts de finale', 2 => 'Demi-finales', 1 => 'Finale'];
        $aDeterminer = ['libelle' => 'À déterminer', 'repeche' => false];
        $tours = [];
        $numero = 0;
        $precedents = [];
        $nombreMatchs = intdiv($places, 2);

        while ($nombreMatchs >= 1) {
            $matchs = [];

            for ($i = 0; $i < $nombreMatchs; $i++) {
                $numero++;
                $libelle = self::nomMatch($nombreMatchs, $i + 1);

                if ($precedents === []) {
                    [$a, $b] = $duels[$i] ?? [$aDeterminer, $aDeterminer];
                    $matchs[] = ['numero' => $numero, 'libelle' => $libelle, 'a' => $a['libelle'], 'b' => $b['libelle'], 'repecheA' => $a['repeche'], 'repecheB' => $b['repeche']];
                } else {
                    $matchs[] = ['numero' => $numero, 'libelle' => $libelle, 'a' => 'Vainqueur '.$precedents[2 * $i], 'b' => 'Vainqueur '.$precedents[2 * $i + 1], 'repecheA' => false, 'repecheB' => false];
                }
            }

            $tours[] = ['nom' => $noms[$nombreMatchs] ?? 'Tour', 'matchs' => $matchs];
            $precedents = array_map(fn (int $k): string => self::nomCourt($nombreMatchs, $k), range(1, $nombreMatchs));
            $nombreMatchs = intdiv($nombreMatchs, 2);
        }

        return $tours;
    }

    /**
     * Version courte pour « Vainqueur 1er quart », « Vainqueur 2e demie ».
     */
    private static function nomCourt(int $nombreMatchs, int $rang): string
    {
        $ordinal = fn (bool $feminin): string => $rang === 1 ? ($feminin ? '1re' : '1er') : $rang.'e';

        return match (true) {
            $nombreMatchs <= 1 => 'de la finale',
            $nombreMatchs <= 2 => $ordinal(true).' demie',
            $nombreMatchs <= 4 => $ordinal(false).' quart',
            $nombreMatchs <= 8 => $ordinal(false).' huitième',
            default => $ordinal(false).' seizième',
        };
    }
}
