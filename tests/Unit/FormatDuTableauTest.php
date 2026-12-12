<?php

use App\Enums\ChoixRepechage;
use App\Enums\FormatTournoi;
use App\Support\Tournois\FormatDuTableau;

test('le tableau final se calcule à partir des poules', function (int $equipes, int $parPoule, int $qualifies, int $poules, int $directs, int $tableau, int $repechage) {
    $format = FormatDuTableau::calculer(FormatTournoi::PoulesEtPhaseFinale, $equipes, $parPoule, $qualifies);

    expect($format->estValide())->toBeTrue()
        ->and($format->nombrePoules)->toBe($poules)
        ->and($format->qualifiesDirects)->toBe($directs)
        ->and($format->tailleTableau)->toBe($tableau)
        ->and($format->placesRepechage)->toBe($repechage);
})->with([
    '16 équipes, 4 poules de 4, 2 qualifiés' => [16, 4, 2, 4, 8, 8, 0],
    '20 équipes, 5 poules de 4, 1 qualifié' => [20, 4, 1, 5, 5, 8, 3],
    '24 équipes, 6 poules de 4, 2 qualifiés' => [24, 4, 2, 6, 12, 16, 4],
    '14 équipes, poules de 4 : la dernière est incomplète' => [14, 4, 2, 4, 8, 8, 0],
    '32 équipes, 8 poules de 4, 2 qualifiés' => [32, 4, 2, 8, 16, 16, 0],
    '6 équipes, 2 poules de 3, 1 qualifié : finale directe' => [6, 3, 1, 2, 2, 2, 0],
]);

test('un format de poules incohérent est refusé avec une explication', function (int $equipes, ?int $parPoule, ?int $qualifies, string $message, ?ChoixRepechage $repechage = null) {
    $format = FormatDuTableau::calculer(FormatTournoi::PoulesEtPhaseFinale, $equipes, $parPoule, $qualifies, $repechage);

    expect($format->estValide())->toBeFalse()
        ->and(implode(' ', $format->erreurs))->toContain($message);
})->with([
    'poules d\'une équipe' => [16, 1, 1, 'au moins 2 équipes'],
    'tous les membres de la poule qualifiés' => [16, 4, 4, 'entre 1 et 3'],
    'plus de 4 qualifiés par poule' => [24, 6, 5, 'entre 1 et 4'],
    'plus de 32 qualifiés' => [64, 4, 3, 'limité à 32'],
    'pas assez de suivants pour les places libres' => [7, 4, 3, 'compléter le tableau (2 place(s) libre(s))'],
    'pas assez de suivants pour les barrages' => [9, 3, 2, 'organiser 2 barrage(s)', ChoixRepechage::Barrage],
]);

test('les places libres vont aux suivants de chaque poule, au-delà d\'une équipe par poule', function () {
    $format = FormatDuTableau::calculer(FormatTournoi::PoulesEtPhaseFinale, 18, 4, 2);

    expect($format->estValide())->toBeTrue()
        ->and($format->nombrePoules)->toBe(5)
        ->and($format->tailleTableau)->toBe(16)
        ->and($format->placesRepechage)->toBe(6);
});

test('une seule poule peut mener à une finale', function () {
    $format = FormatDuTableau::calculer(FormatTournoi::PoulesEtPhaseFinale, 4, 4, 2);

    expect($format->estValide())->toBeTrue()
        ->and($format->tailleTableau)->toBe(2);
});

test('le nombre d\'équipes est borné', function (FormatTournoi $formatTournoi, ?int $equipes, string $message) {
    $format = FormatDuTableau::calculer($formatTournoi, $equipes);

    expect($format->estValide())->toBeFalse()
        ->and(implode(' ', $format->erreurs))->toContain($message);
})->with([
    'aucune' => [FormatTournoi::EliminationDirecte, null, 'au moins 2 équipes'],
    'une seule' => [FormatTournoi::EliminationDirecte, 1, 'au moins 2 équipes'],
    'tour par tour au-delà de 128' => [FormatTournoi::TourParTour, 129, 'ne peut pas dépasser 128'],
    'élimination classique au-delà de 64' => [FormatTournoi::EliminationDirecte, 65, 'limité à 64 équipes'],
]);

test('en élimination directe, le tableau prend la puissance de 2 supérieure', function (int $equipes, int $tableau) {
    $format = FormatDuTableau::calculer(FormatTournoi::EliminationDirecte, $equipes);

    expect($format->estValide())->toBeTrue()
        ->and($format->tailleTableau)->toBe($tableau)
        ->and($format->placesRepechage)->toBe(0);
})->with([
    [2, 2],
    [5, 8],
    [16, 16],
    [17, 32],
    [48, 64],
]);
