<?php

use App\Models\Organisation;
use App\Models\User;
use App\Support\OrganisationCourante;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

/**
 * Exécute un traitement dans le contexte d'une organisation (création de données métier dans les tests).
 *
 * @template T
 *
 * @param  callable(): T  $traitement
 * @return T
 */
function dansOrganisation(Organisation $organisation, callable $traitement): mixed
{
    return app(OrganisationCourante::class)->pour($organisation, $traitement);
}

/**
 * Se place dans l'espace organisateur, comme le font les middlewares de Filament.
 */
function entrerDansLEspace(User $user, Organisation $organisation): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel('organisateur');
    Filament::setTenant($organisation);
    app(OrganisationCourante::class)->definir($organisation);
}

function entrerDansLEspaceEquipe(User $user, Organisation $organisation): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel('equipe');
    Filament::setTenant($organisation);
    app(OrganisationCourante::class)->definir($organisation);
}

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}
