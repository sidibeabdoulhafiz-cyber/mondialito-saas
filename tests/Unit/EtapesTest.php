<?php

use App\Support\Tournois\Etapes;

test('le modèle Challenge est cohérent pour 24 équipes : 23 matchs jusqu\'au champion', function () {
    $validation = Etapes::valider(Etapes::challenge24(), 24);

    expect($validation['ok'])->toBeTrue()
        ->and(array_column($validation['plan'], 'equipes'))->toBe([24, 8, 8, 4, 2])
        ->and(array_column($validation['plan'], 'matchs'))->toBe([12, 4, 4, 2, 1])
        ->and(array_sum(array_column($validation['plan'], 'matchs')))->toBe(23)
        ->and($validation['plan'][0]['directes'])->toBe(4)
        ->and($validation['plan'][2]['protegees_entrantes'])->toBe(4);
});

test('le modèle Challenge ne s\'applique pas tel quel à d\'autres effectifs', function (int $equipes) {
    expect(Etapes::valider(Etapes::challenge24(), $equipes)['ok'])->toBeFalse();
})->with([16, 32, 48]);

test('un format personnalisé de 12 équipes est accepté', function () {
    $etapes = [
        ['nom' => 'Premier tour', 'entrantes' => ['inscrites'], 'appariement' => 'tirage', 'qualification_directe' => true, 'nombre_directes' => 2],
        ['nom' => 'Barrages', 'entrantes' => ['vainqueurs'], 'appariement' => 'tirage'],
        ['nom' => 'Demi-finales', 'entrantes' => ['vainqueurs', 'protegees'], 'appariement' => 'tirage_protege'],
        ['nom' => 'Finale', 'entrantes' => ['vainqueurs'], 'appariement' => 'tableau', 'paires' => '1-2'],
    ];

    $validation = Etapes::valider($etapes, 12, petiteFinale: true);

    expect($validation['ok'])->toBeTrue()
        ->and(array_column($validation['plan'], 'equipes'))->toBe([12, 4, 4, 2]);
});

test('une configuration incohérente est refusée avec le message de Mondialito Sports', function (array $etapes, int $equipes, string $message, bool $petiteFinale = false) {
    $validation = Etapes::valider($etapes, $equipes, $petiteFinale);

    expect($validation['ok'])->toBeFalse()
        ->and(implode(' ', $validation['erreurs']))->toContain($message);
})->with([
    'aucune étape' => [[], 8, 'Ajoutez au moins une étape.'],
    'la 1re étape sans les inscrites' => [[['nom' => 'Tour', 'entrantes' => ['vainqueurs']]], 8, 'la 1re étape réunit les équipes inscrites'],
    'étape suivante sans origine' => [[['entrantes' => ['inscrites']], ['nom' => 'Finale', 'entrantes' => []]], 4, 'choisissez d’où viennent les équipes'],
    'nombre impair' => [[['nom' => 'Tour', 'entrantes' => ['inscrites']]], 7, 'nombre impair d’équipes (7)'],
    'tableau fixe incomplet' => [[['entrantes' => ['inscrites']], ['nom' => 'Finale', 'entrantes' => ['vainqueurs'], 'appariement' => 'tableau', 'paires' => '1-2']], 8, 'le tableau fixe doit utiliser une fois chaque match'],
    'trop de qualifiées directement' => [[['nom' => 'Tour', 'entrantes' => ['inscrites'], 'qualification_directe' => true, 'nombre_directes' => 4]], 8, '4 qualifiées directement sur 4 vainqueurs'],
    'protégées jamais réintégrées' => [[
        ['entrantes' => ['inscrites'], 'qualification_directe' => true, 'nombre_directes' => 2],
        ['nom' => 'Suite', 'entrantes' => ['vainqueurs']],
    ], 16, 'ne rejoignent jamais la compétition'],
    'pas de finale à la fin' => [[['nom' => 'Tour', 'entrantes' => ['inscrites']]], 8, 'La dernière étape doit être une finale'],
    'petite finale sans demi-finales' => [[['nom' => 'Finale', 'entrantes' => ['inscrites']]], 2, 'Le match pour la 3e place demande des demi-finales', true],
]);

test('une étape mal saisie est normalisée', function () {
    $etape = Etapes::normaliser(['type' => 'inconnu', 'appariement' => 'n_importe', 'entrantes' => ['vainqueurs', 'pirates'], 'nombre_directes' => -3]);

    expect($etape)->toMatchArray([
        'nom' => 'Étape',
        'type' => 'auto',
        'appariement' => 'tirage',
        'entrantes' => ['vainqueurs'],
        'nombre_directes' => 0,
        'dernier_recours' => 'tirage_au_sort',
        'performances' => 'etape',
    ]);
});

test('le tirage au sort complète les critères de la qualification directe', function () {
    $etape = Etapes::normaliser(['criteres_directes' => ['buts_marques'], 'dernier_recours' => 'tirage_au_sort']);

    expect(Etapes::criteresDirectes($etape))->toBe(['buts_marques', 'tirage_au_sort'])
        ->and(Etapes::criteresDirectes(Etapes::normaliser(['dernier_recours' => 'aucun'])))->toBe(['difference_buts', 'buts_marques', 'cartons_jaunes']);
});
