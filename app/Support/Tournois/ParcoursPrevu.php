<?php

namespace App\Support\Tournois;

use App\Enums\FormatTournoi;
use App\Models\Tournoi;

/**
 * Parcours d'un tournoi sans poules, calculé à partir des seules règles (aucun match nécessaire) : sert à la fiche
 * du tournoi, au schéma public et à la réunion des présidents. Repris de Mondialito Sports
 * (Moteur::planPrevu, Moteur::plan, Moteur::nomTour, EliminationDirecteService::plan et ::regles).
 */
final class ParcoursPrevu
{
    /** @var array<int, string> */
    private const PREMIER_TOUR = [2 => 'finale', 4 => 'demi_finale', 8 => 'quart_finale', 16 => 'huitieme_finale', 32 => 'seizieme_finale', 64 => 'trente_deuxieme_finale'];

    /** @var array<string, string> */
    public const NOMS = [
        'trente_deuxieme_finale' => 'Trente-deuxièmes de finale',
        'seizieme_finale' => 'Seizièmes de finale',
        'huitieme_finale' => 'Huitièmes de finale',
        'quart_finale' => 'Quarts de finale',
        'demi_finale' => 'Demi-finales',
        'troisieme_place' => 'Match pour la 3e place',
        'finale' => 'Finale',
    ];

    /**
     * Élimination directe classique : taille du tableau, exemptions, premier tour, nombre de tours et de matchs.
     *
     * @return array{equipes: int, taille: int, exemptions: int, premier_tour: ?string, type_premier_tour: ?string, tours: int, matchs: int}
     */
    public static function elimination(int $equipes): array
    {
        $taille = 2;

        while ($taille < $equipes) {
            $taille *= 2;
        }

        $type = self::PREMIER_TOUR[$taille] ?? null;

        return [
            'equipes' => $equipes,
            'taille' => $taille,
            'exemptions' => $taille - $equipes,
            'premier_tour' => $type !== null ? self::NOMS[$type] : null,
            'type_premier_tour' => $type,
            'tours' => (int) log($taille, 2),
            'matchs' => max(0, $equipes - 1),
        ];
    }

    /**
     * Type et nom d'un tour selon le nombre d'équipes qui y entrent.
     *
     * @return array{0: string, 1: string}
     */
    public static function nomTour(int $equipes, int $exemptees, int $numero): array
    {
        return match (true) {
            $equipes === 2 => ['finale', 'Finale'],
            $equipes === 3 && $exemptees === 1 => ['barrage', 'Barrage pour la finale'],
            $equipes === 4 => ['demi_finale', 'Demi-finales'],
            $equipes === 8 => ['quart_finale', 'Quarts de finale'],
            $equipes === 16 => ['huitieme_finale', 'Huitièmes de finale'],
            $equipes === 32 => ['seizieme_finale', 'Seizièmes de finale'],
            $equipes === 64 => ['trente_deuxieme_finale', 'Trente-deuxièmes de finale'],
            default => ['tour', 'Tour '.$numero.' ('.$equipes.' équipes'.($exemptees ? ', '.$exemptees.' exemptée' : '').')'],
        };
    }

    /**
     * Tour par tour. Exemple 24 équipes : 24 → 12 → 6 → 3 (1 exemptée + 1 barrage) → finale.
     *
     * @return list<array{numero: int, nom: string, type: string, equipes: int, matchs: int, exemptes: int, repeches: int, note: ?string}>
     */
    public static function tourParTour(int $equipes, string $regleImpair = 'exemption_tirage'): array
    {
        $tours = [];
        $numero = 0;

        while ($equipes > 1 && $numero < 12) {
            $numero++;
            $exemptes = $repeches = 0;
            $note = null;

            if ($equipes % 2 === 1) {
                if ($regleImpair === 'repechage' && $numero > 1) {
                    $repeches = 1;
                    $note = 'Nombre impair : le meilleur perdant du tour précédent est repêché selon les critères.';
                } else {
                    $exemptes = 1;
                    $note = $regleImpair === 'exemption_criteres' && $numero > 1
                        ? 'Nombre impair : l’équipe la mieux classée selon les critères est exemptée.'
                        : 'Nombre impair : une équipe est exemptée par tirage au sort.';
                }
            }

            $entrants = $equipes + $repeches;
            [$type, $nom] = self::nomTour($entrants, $exemptes, $numero);
            $matchs = intdiv($entrants - $exemptes, 2);
            $tours[] = compact('numero', 'nom', 'type', 'matchs', 'exemptes', 'repeches', 'note') + ['equipes' => $entrants];
            $equipes = $matchs + $exemptes;
        }

        return $tours;
    }

    /**
     * Parcours de n'importe quel tournoi conduit par tours (tour par tour, Challenge, personnalisé).
     * Les erreurs de configuration des étapes sont portées par la première ligne.
     *
     * @return list<array<string, mixed>>
     */
    public static function pour(Tournoi $tournoi, ?int $equipes = null): array
    {
        $equipes ??= (int) $tournoi->max_equipes;

        if ($tournoi->format !== null && ! $tournoi->format->estParEtapes()) {
            $tours = array_map(
                fn (array $tour): array => $tour + ['directes' => 0, 'protegees_entrantes' => 0, 'appariement' => 'tirage', 'paires' => '', 'erreurs' => []],
                self::tourParTour($equipes, $tournoi->regle_impair ?: 'exemption_tirage'),
            );

            // Le match pour la 3e place réunit les deux perdants du tour qui précède la finale : il faut des demi-finales.
            $avantDerniere = $tours[count($tours) - 2] ?? null;

            return $tournoi->petite_finale && $avantDerniere !== null && $avantDerniere['matchs'] === 2
                ? [...$tours, self::petiteFinale()]
                : $tours;
        }

        $validation = Etapes::valider((array) ($tournoi->etapes ?? []), $equipes, (bool) $tournoi->petite_finale);
        $tours = [];

        foreach ($validation['plan'] as $i => $prevu) {
            $etape = $prevu['etape'];
            $type = $etape['type'] !== 'auto' ? $etape['type'] : self::nomTour($prevu['equipes'], 0, $prevu['numero'])[0];
            $notes = [];

            if ($prevu['protegees_entrantes']) {
                $notes[] = $prevu['protegees_entrantes'].' équipe(s) qualifiée(s) directement entrent ici, protégées : elles ne se rencontrent pas.';
            }

            if ($prevu['directes']) {
                $notes[] = 'À la fin de l’étape, les '.$prevu['directes'].' meilleurs vainqueurs ('.Regles::texte(Etapes::criteresDirectes($etape)).') sont qualifiés directement.';
            }

            if ($etape['appariement'] === 'tableau') {
                $notes[] = 'Pas de nouveau tirage : les affiches sont fixées à l’avance.';
            }

            $tours[] = [
                'numero' => $prevu['numero'],
                'nom' => $prevu['nom'],
                'type' => $type,
                'equipes' => $prevu['equipes'],
                'matchs' => $prevu['matchs'],
                'exemptes' => 0,
                'repeches' => 0,
                'directes' => $prevu['directes'],
                'protegees_entrantes' => $prevu['protegees_entrantes'],
                'appariement' => $etape['appariement'],
                'paires' => $etape['paires'],
                'note' => $notes !== [] ? implode(' ', $notes) : null,
                'erreurs' => $i === 0 ? $validation['erreurs'] : [],
            ];
        }

        if ($tours === []) {
            $tours[] = ['numero' => 1, 'nom' => 'Étapes à configurer', 'type' => 'tour', 'equipes' => $equipes, 'matchs' => 0, 'exemptes' => 0,
                'repeches' => 0, 'directes' => 0, 'protegees_entrantes' => 0, 'appariement' => 'tirage', 'paires' => '', 'note' => null,
                'erreurs' => $validation['erreurs']];
        }

        if ($tournoi->petite_finale && $validation['ok']) {
            $tours[] = self::petiteFinale();
        }

        return $tours;
    }

    /**
     * @return array<string, mixed>
     */
    private static function petiteFinale(): array
    {
        return ['numero' => null, 'nom' => self::NOMS['troisieme_place'], 'type' => 'troisieme_place', 'equipes' => 2, 'matchs' => 1,
            'exemptes' => 0, 'repeches' => 0, 'directes' => 0, 'protegees_entrantes' => 0, 'appariement' => 'tableau', 'paires' => '',
            'note' => 'Entre les perdants des demi-finales, joué avec la finale.', 'erreurs' => []];
    }

    /**
     * Règles affichées sur le site avant le début, générées quand l'organisation n'en a pas écrit.
     */
    public static function reglesStandard(Tournoi $tournoi): string
    {
        if (filled($tournoi->regles_elimination)) {
            return $tournoi->regles_elimination;
        }

        $criteres = Regles::texte(Regles::generales($tournoi));
        $nul = Regles::NULS[$tournoi->regle_nul ?: 'tirs_au_but'] ?? Regles::NULS['tirs_au_but'];
        $format = $tournoi->format ?? FormatTournoi::EliminationDirecte;

        if ($format->estParEtapes()) {
            $lignes = collect(array_values((array) ($tournoi->etapes ?? [])))
                ->map(fn (mixed $etape): array => Etapes::normaliser(is_array($etape) ? $etape : []))
                ->map(function (array $etape, int $i): string {
                    $ligne = ($i + 1).'. '.$etape['nom'].' : '.mb_strtolower(Etapes::APPARIEMENTS[$etape['appariement']])
                        .($etape['appariement'] === 'tableau' ? ' ('.$etape['paires'].')' : '');

                    if ($etape['qualification_directe']) {
                        $ligne .= ' ; les '.$etape['nombre_directes'].' meilleurs vainqueurs ('.Regles::texte(Etapes::criteresDirectes($etape)).') sont qualifiés directement et protégés';
                    }

                    return $ligne.'.';
                });

            return $lignes->implode("\n")
                .($tournoi->petite_finale ? "\nMatch pour la 3e place entre les perdants des demi-finales." : '')
                ."\nMatch nul : ".mb_strtolower($nul).'.';
        }

        if ($format === FormatTournoi::TourParTour) {
            return "Élimination directe tour par tour : à chaque tour, les confrontations sont tirées au sort entre les équipes qualifiées.\n"
                .'Match nul : '.mb_strtolower($nul).".\n"
                .'Nombre impair d’équipes : '.mb_strtolower(Regles::IMPAIRS[$tournoi->regle_impair ?: 'exemption_tirage'] ?? '').".\n"
                .'Départage : '.$criteres.'.';
        }

        $plan = self::elimination(max((int) $tournoi->max_equipes, 2));

        return "Élimination directe dès le premier tour : chaque match se joue jusqu’à ce qu’il y ait un vainqueur.\n"
            .'Match nul : '.mb_strtolower($nul).".\n"
            .'Tableau de '.$plan['taille'].' places pour '.$plan['equipes'].' équipes au maximum'
            .($plan['exemptions'] ? ' : les têtes de série les mieux classées sont exemptées du premier tour s’il manque des équipes.' : '.')."\n"
            ."Têtes de série fixées par l’organisation ; les autres équipes sont placées par tirage au sort, publié sur le site.\n"
            ."Les têtes de série 1 et 2 ne peuvent se rencontrer qu’en finale.\n"
            .'Départage : '.$criteres.'.';
    }
}
