<?php

use App\Models\Tournoi;
use App\Support\Tournois\Criteres;
use App\Support\Tournois\Regles;

test('sans réglage, le tournoi applique les critères par défaut', function () {
    expect(Regles::generales(new Tournoi))->toBe(Criteres::DEFAUT)
        ->and(Regles::bareme(new Tournoi))->toBe(['jaune' => 1, 'jaune_rouge' => 3, 'rouge' => 3]);
});

test('les critères inconnus ou en double sont écartés', function () {
    expect(Criteres::nettoyer(['fair_play', 'pirate', 'fair_play', 12, 'victoires']))->toBe(['fair_play', 'victoires']);
});

test('le barème du tournoi complète le barème par défaut', function () {
    $tournoi = new Tournoi(['bareme_fair_play' => ['jaune' => '2', 'rouge' => null, 'autre' => 9]]);

    expect(Regles::bareme($tournoi))->toBe(['jaune' => 2, 'jaune_rouge' => 3, 'rouge' => 3]);
});

test('une phase hérite, remplace ou complète la règle générale', function (string $mode, array $attendus, string $source) {
    $tournoi = new Tournoi([
        'criteres' => ['difference_buts', 'fair_play'],
        'regles_phases' => [['phase' => 'quart_finale', 'mode' => $mode, 'criteres' => ['buts_marques', 'fair_play']]],
    ]);

    expect(Regles::pour($tournoi, Regles::cles('quart_finale', 3)))->toBe(['criteres' => $attendus, 'source' => $source]);
})->with([
    'hérite' => ['herite', ['difference_buts', 'fair_play'], 'Règles générales du tournoi'],
    'propres' => ['propres', ['buts_marques', 'fair_play'], 'Règles propres à cette phase'],
    'combinées' => ['combinees', ['buts_marques', 'fair_play', 'difference_buts'], 'Règles de la phase, puis règles générales'],
]);

test('la clé la plus précise d\'une phase l\'emporte', function () {
    $tournoi = new Tournoi(['regles_phases' => [
        ['phase' => 'tour_2', 'mode' => 'propres', 'criteres' => ['victoires']],
        ['phase' => 'seizieme_finale', 'mode' => 'propres', 'criteres' => ['buts_encaisses']],
    ]]);

    expect(Regles::cles('seizieme_finale', 2))->toBe(['seizieme_finale', 'tour_2'])
        ->and(Regles::pour($tournoi, Regles::cles('seizieme_finale', 2))['criteres'])->toBe(['buts_encaisses'])
        ->and(Regles::pour($tournoi, Regles::cles('tour', 2))['criteres'])->toBe(['victoires'])
        ->and(Regles::cles('groupes'))->toBe(['groupes']);
});

test('les critères s\'écrivent dans l\'ordre pour le public', function () {
    expect(Regles::texte(['difference_buts', 'tirage_au_sort']))->toBe('1. Différence de buts · 2. Tirage au sort');
});
