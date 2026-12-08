<?php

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

test('un format de poules incohérent est refusé avec une explication', function (int $equipes, ?int $parPoule, ?int $qualifies, string $message) {
    $format = FormatDuTableau::calculer(FormatTournoi::PoulesEtPhaseFinale, $equipes, $parPoule, $qualifies);

    expect($format->estValide())->toBeFalse()
        ->and(implode(' ', $format->erreurs))->toContain($message);
})->with([
    'poules de 2' => [16, 2, 1, 'au moins 3 équipes'],
    'tous les membres de la poule qualifiés' => [16, 4, 4, 'entre 1 et 3'],
    'une seule poule' => [4, 4, 2, 'au moins 2 poules'],
    'plus de 32 qualifiés' => [64, 4, 3, 'limité à 32'],
    'trop de places à repêcher' => [18, 4, 2, 'une équipe par poule'],
]);

test('le nombre d\'équipes est borné', function (?int $equipes, string $message) {
    $format = FormatDuTableau::calculer(FormatTournoi::EliminationDirecte, $equipes);

    expect($format->estValide())->toBeFalse()
        ->and(implode(' ', $format->erreurs))->toContain($message);
})->with([
    'aucune' => [null, 'au moins 2 équipes'],
    'une seule' => [1, 'au moins 2 équipes'],
    'au-delà du maximum' => [129, 'ne peut pas dépasser 128'],
    'élimination directe au-delà de 32' => [33, 'limité à 32 équipes'],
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
]);
