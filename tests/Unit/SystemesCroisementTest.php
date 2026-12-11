<?php

use App\Enums\SystemeCroisement;
use App\Support\Tournois\SystemesCroisement;

/**
 * 1er et 2e de 4 poules (A à D), dans l'ordre : 1A, 1B, 1C, 1D, 2A, 2B, 2C, 2D.
 *
 * @return list<array<string, mixed>>
 */
function placesDeQuatrePoules(): array
{
    $places = [];

    foreach ([1, 2] as $rang) {
        foreach (['A', 'B', 'C', 'D'] as $ordre => $poule) {
            $places[] = ['id' => $rang.$poule, 'poule' => $poule, 'ordrePoule' => $ordre, 'rang' => $rang, 'cle' => [0, 0, 0]];
        }
    }

    return $places;
}

test('rotation : le 1er de chaque poule affronte le 2e de la poule suivante', function () {
    expect((new SystemesCroisement)->paires(SystemeCroisement::Rotation, placesDeQuatrePoules()))
        ->toBe([['1A', '2B'], ['1B', '2C'], ['1C', '2D'], ['1D', '2A']]);
});

test('poules jumelées : les duels retour vont dans l\'autre moitié du tableau', function () {
    expect((new SystemesCroisement)->paires(SystemeCroisement::Jumelees, placesDeQuatrePoules()))
        ->toBe([['1A', '2B'], ['1C', '2D'], ['1B', '2A'], ['1D', '2C']]);
});

test('aucun système ne fait se rencontrer deux équipes de la même poule au premier tour', function (SystemeCroisement $systeme) {
    $poules = collect(placesDeQuatrePoules())->pluck('poule', 'id');

    foreach ((new SystemesCroisement)->paires($systeme, placesDeQuatrePoules(), 7) as [$a, $b]) {
        expect($poules[$a])->not->toBe($poules[$b]);
    }
})->with([
    SystemeCroisement::Rotation, SystemeCroisement::Jumelees, SystemeCroisement::Miroir, SystemeCroisement::Classement,
    SystemeCroisement::Protege, SystemeCroisement::TetesDeSerie, SystemeCroisement::Tirage,
]);

test('le tableau défini et le mode libre ne calculent aucun duel', function (SystemeCroisement $systeme) {
    expect((new SystemesCroisement)->paires($systeme, placesDeQuatrePoules()))->toBe([]);
})->with([SystemeCroisement::Personnalise, SystemeCroisement::Libre]);

test('le placement protégé sépare les têtes de série 1 et 2 jusqu\'en finale', function () {
    expect(SystemesCroisement::ordreProtege(8))->toBe([1, 8, 4, 5, 2, 7, 3, 6]);
});

test('un tirage avec graine est reproductible', function () {
    $croisements = new SystemesCroisement;

    expect($croisements->paires(SystemeCroisement::Tirage, placesDeQuatrePoules(), 42))
        ->toBe($croisements->paires(SystemeCroisement::Tirage, placesDeQuatrePoules(), 42));
});
