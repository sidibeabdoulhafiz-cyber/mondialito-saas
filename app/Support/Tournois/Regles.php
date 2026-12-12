<?php

namespace App\Support\Tournois;

use App\Models\Tournoi;

/**
 * Règles de classement d'un tournoi sur deux niveaux :
 *  1. la règle générale du tournoi (critères ordonnés) ;
 *  2. des règles particulières par phase, qui héritent de la règle générale, la remplacent ou la complètent.
 *
 * Une phase se désigne par une clé : « groupes », « tour_1 », « tour_2 »… (ordre de jeu), ou par son type
 * (« seizieme_finale », « quart_finale », « barrage », « finale »…). La clé la plus précise l'emporte.
 */
final class Regles
{
    /** @var array<string, string> */
    public const MODES = [
        'herite' => 'Hérite des règles générales',
        'propres' => 'Ses propres critères',
        'combinees' => 'Ses critères, puis les règles générales',
    ];

    /** @var array<string, string> */
    public const NULS = [
        'tirs_au_but' => 'Tirs au but',
        'prolongations_tab' => 'Prolongations puis tirs au but',
        'criteres' => 'Critères de départage du tournoi (si le règlement le prévoit)',
    ];

    /** @var array<string, string> */
    public const IMPAIRS = [
        'exemption_tirage' => 'Une équipe exemptée par tirage au sort',
        'exemption_criteres' => 'L’équipe la mieux classée selon les critères est exemptée',
        'repechage' => 'Le meilleur perdant est repêché selon les critères',
    ];

    /**
     * Phases qui peuvent avoir leurs propres règles. Les seizièmes et trente-deuxièmes sont proposés aussi.
     *
     * @var array<string, string>
     */
    public const PHASES = [
        'groupes' => 'Phase de groupes',
        'tour_1' => '1er tour',
        'tour_2' => '2e tour',
        'tour_3' => '3e tour',
        'tour_4' => '4e tour',
        'tour_5' => '5e tour',
        'trente_deuxieme_finale' => 'Trente-deuxièmes de finale',
        'seizieme_finale' => 'Seizièmes de finale',
        'huitieme_finale' => 'Huitièmes de finale',
        'quart_finale' => 'Quarts de finale',
        'demi_finale' => 'Demi-finales',
        'barrage' => 'Barrage',
        'finale' => 'Finale',
    ];

    /**
     * @return list<string>
     */
    public static function generales(Tournoi $tournoi): array
    {
        return Criteres::nettoyer((array) ($tournoi->criteres ?? [])) ?: Criteres::DEFAUT;
    }

    /**
     * @return array{jaune: int, jaune_rouge: int, rouge: int}
     */
    public static function bareme(Tournoi $tournoi): array
    {
        $personnalise = array_filter((array) ($tournoi->bareme_fair_play ?? []), fn (mixed $valeur): bool => is_numeric($valeur));

        return array_map('intval', array_merge(Criteres::BAREME_DEFAUT, array_intersect_key($personnalise, Criteres::BAREME_DEFAUT)));
    }

    /**
     * Clés possibles d'une phase, de la plus précise à la plus générale.
     *
     * @return list<string>
     */
    public static function cles(?string $type, ?int $numeroTour = null): array
    {
        return array_values(array_filter([
            $type === 'groupes' ? 'groupes' : null,
            $type !== null && ! in_array($type, ['groupes', 'tour'], true) ? $type : null,
            $numeroTour ? 'tour_'.$numeroTour : null,
        ]));
    }

    /**
     * Règle particulière qui s'applique, ou null : la règle générale.
     *
     * @param  list<string>  $cles
     * @return array<string, mixed>|null
     */
    public static function particuliere(Tournoi $tournoi, array $cles): ?array
    {
        $regles = collect((array) ($tournoi->regles_phases ?? []))
            ->filter(fn (mixed $regle): bool => is_array($regle) && filled($regle['phase'] ?? null));

        foreach ($cles as $cle) {
            $regle = $regles->first(fn (array $regle): bool => $regle['phase'] === $cle);

            if ($regle !== null) {
                return $regle;
            }
        }

        return null;
    }

    /**
     * Critères à appliquer, dans l'ordre, pour une phase.
     *
     * @param  list<string>  $cles
     * @return array{criteres: list<string>, source: string}
     */
    public static function pour(Tournoi $tournoi, array $cles): array
    {
        $generales = self::generales($tournoi);
        $regle = self::particuliere($tournoi, $cles);
        $propres = Criteres::nettoyer((array) ($regle['criteres'] ?? []));

        if ($regle === null || ($regle['mode'] ?? 'herite') === 'herite' || $propres === []) {
            return ['criteres' => $generales, 'source' => 'Règles générales du tournoi'];
        }

        if ($regle['mode'] === 'propres') {
            return ['criteres' => $propres, 'source' => 'Règles propres à cette phase'];
        }

        return ['criteres' => Criteres::nettoyer([...$propres, ...$generales]), 'source' => 'Règles de la phase, puis règles générales'];
    }

    /**
     * @param  list<string>  $criteres
     */
    public static function texte(array $criteres): string
    {
        return collect($criteres)->map(fn (string $critere, int $i): string => ($i + 1).'. '.Criteres::libelle($critere))->implode(' · ');
    }
}
