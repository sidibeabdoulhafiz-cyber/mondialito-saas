<?php

namespace App\Support\Tournois;

/**
 * Formats « par étapes » (Challenge et personnalisé) : une compétition = une suite d'étapes enregistrée dans
 * le tournoi (tournois.etapes). Repris de Mondialito Sports (App\Services\Competition\Etapes).
 *
 * Une étape, c'est :
 *  - un nom et un type de phase (tour, barrage, huitièmes, quarts, demi-finales, finale) ;
 *  - les équipes entrantes : « inscrites » (1re étape), ou une combinaison de « vainqueurs » (de l'étape précédente,
 *    hors équipes protégées), « protegees » (qualifiées directement par une étape antérieure) et « perdants » ;
 *  - l'appariement : « tirage » (intégral), « tirage_protege » (deux protégées ne se rencontrent jamais) ou
 *    « tableau » (paires fixes à partir des matchs de l'étape précédente : « 1-4, 2-3 ») ;
 *  - une qualification directe facultative : après l'étape, les N meilleurs vainqueurs selon des critères
 *    ordonnés deviennent « protégés » et sautent l'étape suivante.
 *
 * Le format Challenge (24 équipes) n'est qu'un modèle de cette mécanique ; le format personnalisé l'édite librement.
 */
final class Etapes
{
    public const MAX_ETAPES = 10;

    /** @var array<string, string> */
    public const ENTRANTES = [
        'inscrites' => 'Équipes inscrites',
        'vainqueurs' => 'Vainqueurs de l’étape précédente',
        'protegees' => 'Équipes qualifiées directement (protégées)',
        'perdants' => 'Perdants de l’étape précédente',
    ];

    /** @var array<string, string> */
    public const APPARIEMENTS = [
        'tirage' => 'Tirage au sort intégral',
        'tirage_protege' => 'Tirage avec protection (deux protégées ne se rencontrent pas)',
        'tableau' => 'Tableau fixe (paires à partir des matchs précédents)',
    ];

    /** @var array<string, string> */
    public const TYPES = [
        'auto' => 'Automatique (selon le nombre d’équipes)',
        'tour' => 'Tour',
        'barrage' => 'Barrages',
        'huitieme_finale' => 'Huitièmes de finale',
        'quart_finale' => 'Quarts de finale',
        'demi_finale' => 'Demi-finales',
        'finale' => 'Finale',
    ];

    /** @var array<string, string> */
    public const PERFORMANCES = ['etape' => 'Cette étape seulement', 'cumul' => 'Tous les matchs joués'];

    /** @var array<string, string> */
    public const DERNIERS_RECOURS = ['tirage_au_sort' => 'Tirage au sort', 'aucun' => 'Aucun (ordre d’inscription)'];

    /**
     * Modèle « Challenge » pour 24 équipes (spécification de référence).
     *
     * @return list<array<string, mixed>>
     */
    public static function challenge24(): array
    {
        return [
            ['nom' => 'Premier tour', 'type' => 'tour', 'entrantes' => ['inscrites'], 'appariement' => 'tirage',
                'qualification_directe' => true, 'nombre_directes' => 4,
                'criteres_directes' => ['buts_marques', 'difference_buts', 'buts_encaisses', 'fair_play'],
                'dernier_recours' => 'tirage_au_sort', 'performances' => 'etape'],
            ['nom' => 'Barrages', 'type' => 'barrage', 'entrantes' => ['vainqueurs'], 'appariement' => 'tirage'],
            ['nom' => 'Quarts de finale', 'type' => 'quart_finale', 'entrantes' => ['vainqueurs', 'protegees'], 'appariement' => 'tirage_protege'],
            ['nom' => 'Demi-finales', 'type' => 'demi_finale', 'entrantes' => ['vainqueurs'], 'appariement' => 'tableau', 'paires' => '1-4, 2-3'],
            ['nom' => 'Finale', 'type' => 'finale', 'entrantes' => ['vainqueurs'], 'appariement' => 'tableau', 'paires' => '1-2'],
        ];
    }

    /**
     * @param  array<string, mixed>  $etape
     * @return array{nom: string, type: string, entrantes: list<string>, appariement: string, paires: string, qualification_directe: bool, nombre_directes: int, criteres_directes: list<string>, dernier_recours: string, performances: string}
     */
    public static function normaliser(array $etape): array
    {
        $dernierRecours = $etape['dernier_recours'] ?? 'tirage_au_sort';

        return [
            'nom' => trim((string) ($etape['nom'] ?? '')) ?: 'Étape',
            'type' => array_key_exists($etape['type'] ?? '', self::TYPES) ? $etape['type'] : 'auto',
            'entrantes' => array_values(array_intersect(array_keys(self::ENTRANTES), (array) ($etape['entrantes'] ?? []))),
            'appariement' => array_key_exists($etape['appariement'] ?? '', self::APPARIEMENTS) ? $etape['appariement'] : 'tirage',
            'paires' => trim((string) ($etape['paires'] ?? '')),
            'qualification_directe' => (bool) ($etape['qualification_directe'] ?? false),
            'nombre_directes' => max(0, (int) ($etape['nombre_directes'] ?? 0)),
            'criteres_directes' => Criteres::nettoyer((array) ($etape['criteres_directes'] ?? [])),
            'dernier_recours' => array_key_exists((string) $dernierRecours, self::DERNIERS_RECOURS) ? $dernierRecours : 'tirage_au_sort',
            'performances' => ($etape['performances'] ?? 'etape') === 'cumul' ? 'cumul' : 'etape',
        ];
    }

    /**
     * « 1-4, 2-3 » → [[1, 4], [2, 3]]
     *
     * @return list<array{0: int, 1: int}>
     */
    public static function paires(string $texte): array
    {
        preg_match_all('/(\d+)\s*[-–]\s*(\d+)/u', $texte, $correspondances, PREG_SET_ORDER);

        return array_map(fn (array $paire): array => [(int) $paire[1], (int) $paire[2]], $correspondances);
    }

    /**
     * Critères de la qualification directe, complétés par le critère de dernier recours.
     *
     * @param  array{criteres_directes: list<string>, dernier_recours: string}  $etape
     * @return list<string>
     */
    public static function criteresDirectes(array $etape): array
    {
        $criteres = $etape['criteres_directes'] ?: Criteres::DEFAUT;

        if ($etape['dernier_recours'] === 'tirage_au_sort' && ! in_array('tirage_au_sort', $criteres, true)) {
            $criteres[] = 'tirage_au_sort';
        }

        return $criteres;
    }

    /**
     * Vérifie la cohérence mathématique de toute la compétition pour $equipes équipes, sans rien créer.
     *
     * @param  array<mixed>  $etapes
     * @return array{ok: bool, erreurs: list<string>, plan: list<array<string, mixed>>}
     */
    public static function valider(array $etapes, int $equipes, bool $petiteFinale = false): array
    {
        $erreurs = [];
        $plan = [];
        $etapes = array_values(array_map(
            fn (mixed $etape): array => self::normaliser(is_array($etape) ? $etape : []),
            $etapes,
        ));

        if ($etapes === []) {
            return ['ok' => false, 'erreurs' => ['Ajoutez au moins une étape.'], 'plan' => []];
        }

        if ($equipes < 2) {
            $erreurs[] = 'Il faut au moins 2 équipes.';
        }

        $vainqueurs = $perdants = $protegees = 0;

        foreach ($etapes as $i => $etape) {
            $numero = $i + 1;
            $libelle = 'Étape '.$numero.' (« '.$etape['nom'].' »)';
            $entrantes = $etape['entrantes'];

            if ($i === 0 && $entrantes !== ['inscrites']) {
                $erreurs[] = $libelle.' : la 1re étape réunit les équipes inscrites.';
            }

            if ($i > 0 && ($entrantes === [] || in_array('inscrites', $entrantes, true))) {
                $erreurs[] = $libelle.' : choisissez d’où viennent les équipes (vainqueurs, protégées, perdants).';
            }

            $avecProtegees = in_array('protegees', $entrantes, true);
            $entrees = $i === 0 ? $equipes : (in_array('vainqueurs', $entrantes, true) ? $vainqueurs : 0)
                + ($avecProtegees ? $protegees : 0)
                + (in_array('perdants', $entrantes, true) ? $perdants : 0);
            $protegeesEntrantes = $avecProtegees ? $protegees : 0;

            if ($i > 0 && ! $avecProtegees && $protegees > 0 && $i === count($etapes) - 1) {
                $erreurs[] = $protegees.' équipe(s) qualifiée(s) directement ne rejoignent jamais la compétition : ajoutez « protégées » à une étape.';
            }

            if ($entrees < 2) {
                $erreurs[] = $libelle.' : '.$entrees.' équipe(s) seulement, impossible de jouer un match.';

                break;
            }

            if ($entrees % 2 === 1) {
                $erreurs[] = $libelle.' : nombre impair d’équipes ('.$entrees.'). Ajustez le nombre d’équipes qualifiées directement ou les étapes.';
            }

            $matchs = intdiv($entrees, 2);

            if ($etape['appariement'] === 'tirage_protege' && $protegeesEntrantes > $entrees - $protegeesEntrantes) {
                $erreurs[] = $libelle.' : '.$protegeesEntrantes.' équipes protégées pour '.($entrees - $protegeesEntrantes).' non protégées : deux protégées se rencontreraient.';
            }

            if ($etape['appariement'] === 'tableau') {
                $matchsPrecedents = $i > 0 ? $plan[$i - 1]['matchs'] : 0;
                $paires = self::paires($etape['paires']);
                $utilises = $paires === [] ? [] : array_merge(...$paires);
                sort($utilises);

                if ($i === 0 || $paires === [] || $utilises !== range(1, max(1, $matchsPrecedents)) || $entrantes !== ['vainqueurs']) {
                    $exemple = implode(', ', array_map(
                        fn (int $k): string => $k.'-'.($i > 0 ? $matchsPrecedents + 1 - $k : 2),
                        range(1, max(1, intdiv($i > 0 ? $matchsPrecedents : 2, 2))),
                    ));
                    $erreurs[] = $libelle.' : le tableau fixe doit utiliser une fois chaque match de l’étape précédente (ex. « '.$exemple.' »), avec les seuls vainqueurs.';
                }
            }

            $directes = $etape['qualification_directe'] ? $etape['nombre_directes'] : 0;

            if ($directes >= $matchs) {
                $erreurs[] = $libelle.' : '.$directes.' qualifiées directement sur '.$matchs.' vainqueurs, il ne resterait personne pour l’étape suivante.';
            }

            $plan[] = [
                'numero' => $numero,
                'nom' => $etape['nom'],
                'type' => $etape['type'],
                'equipes' => $entrees,
                'matchs' => $matchs,
                'protegees_entrantes' => $protegeesEntrantes,
                'directes' => $directes,
                'appariement' => $etape['appariement'],
                'paires' => $etape['paires'],
                'etape' => $etape,
            ];

            $protegees = $protegees - $protegeesEntrantes + $directes;
            $vainqueurs = $matchs - $directes;
            $perdants = $matchs;
        }

        $derniere = end($plan);

        if ($derniere !== false && $erreurs === [] && ($derniere['matchs'] !== 1 || $protegees > 0)) {
            $erreurs[] = 'La dernière étape doit être une finale : 2 équipes, 1 match, un champion (actuellement '.$derniere['equipes'].' équipes).';
        }

        if ($petiteFinale && count($plan) < 2) {
            $erreurs[] = 'Le match pour la 3e place demande des demi-finales avant la finale.';
        }

        $erreurs = array_values(array_unique($erreurs));

        return ['ok' => $erreurs === [], 'erreurs' => $erreurs, 'plan' => $plan];
    }
}
