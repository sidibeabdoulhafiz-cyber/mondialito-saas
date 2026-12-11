<?php

use App\Models\Tournoi;
use App\Support\Tournois\TableauPersonnalise;

test('les modèles proposés sont valables', function (array $modele) {
    expect(TableauPersonnalise::erreurs($modele))->toBe([]);
})->with([
    '2 poules' => [TableauPersonnalise::MODELE_2_POULES],
    '4 poules' => [TableauPersonnalise::MODELE_4_POULES],
    '8 poules' => [TableauPersonnalise::MODELE_8_POULES],
]);

test('les duels et les paires se lisent comme on les annonce aux présidents', function () {
    expect(TableauPersonnalise::duels('1a-2b, 1B – 2A, r1-3c'))->toBe([['1A', '2B'], ['1B', '2A'], ['R1', '3C']])
        ->and(TableauPersonnalise::paires('QF1-QF3, QF2-QF4'))->toBe([[1, 3], [2, 4]]);
});

test('une configuration incorrecte est expliquée', function (array $config, string $message, ?array $codes = null) {
    expect(implode(' ', TableauPersonnalise::erreurs($config, $codes)))->toContain($message);
})->with([
    'rien d\'écrit' => [['premier' => ''], 'Écrivez les duels du premier tour'],
    'place en double' => [['premier' => '1A-2B, 1A-2A'], 'Une même place est utilisée deux fois'],
    '3 duels' => [['premier' => '1A-2B, 1B-2A, 1C-2C'], '3 duels au premier tour'],
    'tour suivant incomplet' => [['premier' => '1A-2B, 1B-2A, 1C-2D, 1D-2C', 'suivants' => ['1-3']], 'Tour 2 : chaque match du tour précédent (1 à 4)'],
    'place inconnue' => [['premier' => '1A-2E'], 'Places inconnues pour ce tournoi : 2E', ['1A', '2A', '1B', '2B']],
]);

test('les tours suivants enregistrés par le répéteur sont relus', function () {
    $config = TableauPersonnalise::config(['premier' => ' 1A-2B, 1B-2A ', 'suivants' => [['paires' => '1-2'], ['paires' => '']]]);

    expect($config)->toBe(['premier' => '1A-2B, 1B-2A', 'suivants' => ['1-2']])
        ->and(TableauPersonnalise::erreurs($config))->toBe([]);
});

test('les places et les matchs ont des libellés lisibles', function () {
    expect(TableauPersonnalise::libellePlace('1A'))->toBe('1er A')
        ->and(TableauPersonnalise::libellePlace('2B'))->toBe('2e B')
        ->and(TableauPersonnalise::libellePlace('R2'))->toBe('Repêché 2')
        ->and(TableauPersonnalise::libelleMatch(4, 3))->toBe('QF3')
        ->and(TableauPersonnalise::libelleMatch(1, 1))->toBe('Finale');
});

test('les places possibles suivent les poules prévues', function () {
    $tournoi = new Tournoi(['max_equipes' => 8, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);

    expect(TableauPersonnalise::codesPossibles($tournoi, 1))->toBe(['1A', '2A', '3A', '1B', '2B', '3B', 'R1']);
});
