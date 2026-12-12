<?php

use App\Enums\FormatTournoi;
use App\Models\Tournoi;
use App\Support\Tournois\Etapes;
use App\Support\Tournois\ParcoursPrevu;

test('tour par tour, 24 équipes : 24 → 12 → 6 → 3 → finale, 23 matchs', function () {
    $tours = ParcoursPrevu::tourParTour(24);

    expect(array_column($tours, 'equipes'))->toBe([24, 12, 6, 3, 2])
        ->and(array_column($tours, 'nom'))->toBe(['Tour 1 (24 équipes)', 'Tour 2 (12 équipes)', 'Tour 3 (6 équipes)', 'Barrage pour la finale', 'Finale'])
        ->and(array_sum(array_column($tours, 'matchs')))->toBe(23)
        ->and($tours[3]['exemptes'])->toBe(1)
        ->and($tours[3]['note'])->toBe('Nombre impair : une équipe est exemptée par tirage au sort.');
});

test('le repêchage du meilleur perdant remplace l\'exemption après le premier tour', function () {
    $tours = ParcoursPrevu::tourParTour(24, 'repechage');

    expect($tours[3])->toMatchArray(['equipes' => 4, 'repeches' => 1, 'exemptes' => 0, 'nom' => 'Demi-finales'])
        ->and($tours[3]['note'])->toContain('le meilleur perdant du tour précédent est repêché');
});

test('au premier tour, un nombre impair se règle toujours par tirage au sort', function () {
    expect(ParcoursPrevu::tourParTour(7, 'exemption_criteres')[0]['note'])->toBe('Nombre impair : une équipe est exemptée par tirage au sort.');
});

test('l\'élimination classique prend la puissance de 2 supérieure, avec des exemptions', function (int $equipes, int $taille, int $exemptions, string $premierTour) {
    $plan = ParcoursPrevu::elimination($equipes);

    expect($plan)->toMatchArray(['taille' => $taille, 'exemptions' => $exemptions, 'premier_tour' => $premierTour, 'matchs' => $equipes - 1]);
})->with([
    [12, 16, 4, 'Huitièmes de finale'],
    [24, 32, 8, 'Seizièmes de finale'],
    [48, 64, 16, 'Trente-deuxièmes de finale'],
]);

test('le parcours d\'un Challenge reprend ses étapes et la petite finale', function () {
    $tournoi = new Tournoi(['format' => FormatTournoi::Challenge, 'max_equipes' => 24, 'etapes' => Etapes::challenge24(), 'petite_finale' => true]);

    $tours = ParcoursPrevu::pour($tournoi);

    expect(array_column($tours, 'nom'))->toBe(['Premier tour', 'Barrages', 'Quarts de finale', 'Demi-finales', 'Finale', 'Match pour la 3e place'])
        ->and($tours[0]['note'])->toContain('les 4 meilleurs vainqueurs')
        ->and($tours[2]['note'])->toContain('4 équipe(s) qualifiée(s) directement entrent ici')
        ->and($tours[3]['note'])->toBe('Pas de nouveau tirage : les affiches sont fixées à l’avance.');
});

test('la petite finale du tour par tour n\'existe qu\'après des demi-finales', function () {
    $avecDemies = new Tournoi(['format' => FormatTournoi::TourParTour, 'max_equipes' => 16, 'petite_finale' => true]);
    $sansDemies = new Tournoi(['format' => FormatTournoi::TourParTour, 'max_equipes' => 24, 'petite_finale' => true]);

    expect(last(ParcoursPrevu::pour($avecDemies))['type'])->toBe('troisieme_place')
        ->and(last(ParcoursPrevu::pour($sansDemies))['type'])->toBe('finale');
});

test('les règles standard décrivent le format quand l\'organisation n\'en a pas écrit', function () {
    $challenge = new Tournoi(['format' => FormatTournoi::Challenge, 'max_equipes' => 24, 'etapes' => Etapes::challenge24()]);
    $classique = new Tournoi(['format' => FormatTournoi::EliminationDirecte, 'max_equipes' => 12]);
    $ecrites = new Tournoi(['format' => FormatTournoi::EliminationDirecte, 'regles_elimination' => 'Nos règles.']);

    expect(ParcoursPrevu::reglesStandard($challenge))
        ->toContain('1. Premier tour : tirage au sort intégral ; les 4 meilleurs vainqueurs')
        ->toContain('4. Demi-finales : tableau fixe (paires à partir des matchs précédents) (1-4, 2-3).')
        ->and(ParcoursPrevu::reglesStandard($classique))->toContain('Tableau de 16 places pour 12 équipes au maximum')
        ->and(ParcoursPrevu::reglesStandard($ecrites))->toBe('Nos règles.');
});
