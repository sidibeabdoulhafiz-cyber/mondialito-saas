<?php

namespace App\Support\Tournois;

use App\Models\Tournoi;

/**
 * Tableau final défini par l'organisation, écrit comme on l'annonce aux présidents :
 *
 *   Premier tour : « 1A-2B, 1B-2A, 1C-2D, 1D-2C »   (QF1 = 1er A contre 2e B, QF2 = 1er B contre 2e A…)
 *   Tour suivant : « 1-3, 2-4 »                       (DF1 = vainqueur QF1 contre vainqueur QF3…)
 *   Tour suivant : « 1-2 »                            (finale)
 *
 * Codes de places : rang + lettre de poule (« 1A », « 2B »), ou « R1 », « R2 »… pour les repêchés, du mieux au
 * moins bien classé. Enregistré dans tournois.tableau_final = ['premier' => '…', 'suivants' => ['…', '…']].
 * Repris de Mondialito Sports (App\Services\TableauPersonnalise).
 */
final class TableauPersonnalise
{
    /** @var array{premier: string, suivants: list<string>} */
    public const MODELE_4_POULES = ['premier' => '1A-2B, 1B-2A, 1C-2D, 1D-2C', 'suivants' => ['1-3, 2-4', '1-2']];

    /** @var array{premier: string, suivants: list<string>} */
    public const MODELE_2_POULES = ['premier' => '1A-2B, 1B-2A', 'suivants' => ['1-2']];

    /** @var array{premier: string, suivants: list<string>} */
    public const MODELE_8_POULES = ['premier' => '1A-2B, 1B-2A, 1C-2D, 1D-2C, 1E-2F, 1F-2E, 1G-2H, 1H-2G', 'suivants' => ['1-3, 2-4, 5-7, 6-8', '1-3, 2-4', '1-2']];

    /**
     * Modèles proposés dans la fiche du tournoi.
     *
     * @return array<string, array{libelle: string, modele: array{premier: string, suivants: list<string>}}>
     */
    public static function modeles(): array
    {
        return [
            '4' => ['libelle' => '4 poules : QF1 1er A–2e B, QF2 1er B–2e A, QF3 1er C–2e D, QF4 1er D–2e C ; DF1 QF1–QF3, DF2 QF2–QF4', 'modele' => self::MODELE_4_POULES],
            '2' => ['libelle' => '2 poules : DF1 1er A–2e B, DF2 1er B–2e A', 'modele' => self::MODELE_2_POULES],
            '8' => ['libelle' => '8 poules : huitièmes croisés A/B, C/D, E/F, G/H', 'modele' => self::MODELE_8_POULES],
        ];
    }

    /**
     * « 1A-2B, 1B-2A » → [['1A', '2B'], ['1B', '2A']] (codes en majuscules)
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function duels(string $texte): array
    {
        preg_match_all('/([0-9]+[A-Za-z]|[Rr][0-9]+)\s*[-–]\s*([0-9]+[A-Za-z]|[Rr][0-9]+)/u', $texte, $correspondances, PREG_SET_ORDER);

        return array_map(fn (array $duel): array => [strtoupper($duel[1]), strtoupper($duel[2])], $correspondances);
    }

    /**
     * « 1-3, 2-4 » ou « QF1-QF3, QF2-QF4 » → [[1, 3], [2, 4]]
     *
     * @return list<array{0: int, 1: int}>
     */
    public static function paires(string $texte): array
    {
        preg_match_all('/[A-Za-z]*\s*(\d+)\s*[-–]\s*[A-Za-z]*\s*(\d+)/u', $texte, $correspondances, PREG_SET_ORDER);

        return array_map(fn (array $paire): array => [(int) $paire[1], (int) $paire[2]], $correspondances);
    }

    /**
     * Configuration lue du tournoi. Les tours suivants sont acceptés sous forme de textes ou de lignes
     * de répéteur ([['paires' => '1-3, 2-4']]).
     *
     * @param  array<string, mixed>|null  $tableau
     * @return array{premier: string, suivants: list<string>}
     */
    public static function config(?array $tableau): array
    {
        $tableau ??= [];

        return [
            'premier' => trim((string) ($tableau['premier'] ?? '')),
            'suivants' => array_values(array_filter(array_map(
                fn (mixed $suivant): string => trim(is_array($suivant) ? (string) ($suivant['paires'] ?? '') : (string) $suivant),
                (array) ($tableau['suivants'] ?? []),
            ), fn (string $suivant): bool => $suivant !== '')),
        ];
    }

    /**
     * Préfixe des matchs selon le nombre de matchs du tour : SF, HF, QF, DF, Finale.
     */
    public static function prefixe(int $nombreMatchs): string
    {
        return match (true) {
            $nombreMatchs <= 1 => 'Finale',
            $nombreMatchs <= 2 => 'DF',
            $nombreMatchs <= 4 => 'QF',
            $nombreMatchs <= 8 => 'HF',
            $nombreMatchs <= 16 => 'SF',
            default => 'M',
        };
    }

    public static function libelleMatch(int $nombreMatchs, int $numero): string
    {
        return $nombreMatchs <= 1 ? 'Finale' : self::prefixe($nombreMatchs).$numero;
    }

    /**
     * « 1A » → « 1er A », « R2 » → « Repêché 2 »
     */
    public static function libellePlace(string $code): string
    {
        if (preg_match('/^R(\d+)$/', $code, $repeche)) {
            return 'Repêché '.$repeche[1];
        }

        if (! preg_match('/^(\d+)([A-Z])$/', $code, $place)) {
            return $code;
        }

        return ((int) $place[1] === 1 ? '1er' : $place[1].'e').' '.$place[2];
    }

    /**
     * Vérifie la configuration, sans rien créer. $codesPossibles : places existantes (« 1A », « R1 »…),
     * ou null pour ne vérifier que la forme.
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>|null  $codesPossibles
     * @return list<string>
     */
    public static function erreurs(array $config, ?array $codesPossibles = null): array
    {
        $erreurs = [];
        $duels = self::duels((string) ($config['premier'] ?? ''));

        if ($duels === []) {
            return ['Écrivez les duels du premier tour, par exemple « 1A-2B, 1B-2A, 1C-2D, 1D-2C ».'];
        }

        $codes = array_merge(...$duels);

        if (count($codes) !== count(array_unique($codes))) {
            $erreurs[] = 'Une même place est utilisée deux fois au premier tour.';
        }

        if ($codesPossibles !== null && ($inconnus = array_diff($codes, $codesPossibles)) !== []) {
            $erreurs[] = 'Places inconnues pour ce tournoi : '.implode(', ', $inconnus).'.';
        }

        $nombre = count($duels);

        if (($nombre & ($nombre - 1)) !== 0) {
            $erreurs[] = $nombre.' duels au premier tour : il en faut 1, 2, 4, 8 ou 16 pour arriver à une finale.';
        }

        foreach (array_values((array) ($config['suivants'] ?? [])) as $i => $texte) {
            $texte = is_array($texte) ? (string) ($texte['paires'] ?? '') : (string) $texte;

            if (trim($texte) === '') {
                continue;
            }

            $paires = self::paires($texte);
            $utilises = $paires === [] ? [] : array_merge(...$paires);
            sort($utilises);

            if ($utilises !== range(1, max(1, $nombre)) || count($paires) * 2 !== $nombre) {
                $exemple = implode(', ', array_map(fn (int $k): string => $k.'-'.($k + intdiv($nombre, 2)), range(1, max(1, intdiv($nombre, 2)))));
                $erreurs[] = 'Tour '.($i + 2).' : chaque match du tour précédent (1 à '.$nombre.') doit être utilisé une fois, par exemple « '.$exemple.' ».';

                break;
            }

            $nombre = count($paires);
        }

        return $erreurs;
    }

    /**
     * Places prévues d'un tournoi : « 1A », « 2A »… selon le nombre de poules et de qualifiés (plus le rang suivant,
     * pour les places libres), puis « R1 » à « R4 ». Les vraies poules remplaceront les poules prévues au lot des poules.
     *
     * @return list<string>
     */
    public static function codesPossibles(Tournoi $tournoi, int $repeches = 4): array
    {
        $qualifies = max(1, (int) ($tournoi->qualifies_par_poule ?: 2));
        $nombrePoules = (int) ceil(max(2, (int) $tournoi->max_equipes) / max(2, (int) ($tournoi->equipes_par_poule ?: 4)));
        $codes = [];

        foreach (range(0, max(0, $nombrePoules - 1)) as $i) {
            for ($rang = 1; $rang <= $qualifies + 1; $rang++) {
                $codes[] = $rang.chr(65 + $i);
            }
        }

        for ($i = 1; $i <= $repeches; $i++) {
            $codes[] = 'R'.$i;
        }

        return $codes;
    }

    /**
     * Appariement du tour n°$index (0 = 2e tour), ou null s'il n'est pas défini.
     *
     * @param  array<string, mixed>|null  $tableau
     * @return list<array{0: int, 1: int}>|null
     */
    public static function pairesTour(?array $tableau, int $index): ?array
    {
        $suivant = self::config($tableau)['suivants'][$index] ?? null;

        return $suivant !== null ? self::paires($suivant) : null;
    }
}
