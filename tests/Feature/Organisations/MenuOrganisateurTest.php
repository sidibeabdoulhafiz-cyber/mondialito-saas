<?php

use App\Enums\RoleOrganisation;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Roles;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Support\Facades\DB;

/**
 * @return array{0: list<string>, 1: list<string>} adresses des entrées toujours visibles, puis de celles rangées dessous
 */
function menuDe(User $user, Organisation $organisation): array
{
    entrerDansLEspace($user, $organisation);
    $entrees = collect(Filament::getNavigation())->flatMap(fn (NavigationGroup $groupe) => collect($groupe->getItems()));

    return [
        $entrees->map(fn (NavigationItem $entree): string => (string) $entree->getUrl())->values()->all(),
        $entrees->flatMap(fn (NavigationItem $entree) => collect($entree->getChildItems()))->map(fn (NavigationItem $entree): string => (string) $entree->getUrl())->values()->all(),
    ];
}

test('le menu range les écrans secondaires sans en perdre un seul', function (RoleOrganisation $role, ?string $forfait) {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->avecMembre($user, $role)
        ->create(['forfait_id' => $forfait ? Forfait::query()->where('slug', $forfait)->sole()->id : null]);
    [$visibles, $rangees] = menuDe($user, $organisation);
    $panneau = Filament::getCurrentPanel();

    $attendues = collect($panneau->getResources())->filter(fn (string $ecran): bool => $ecran::canAccess())
        ->merge(collect($panneau->getPages())->filter(fn (string $ecran): bool => $ecran::canAccess()))
        ->map(fn (string $ecran): string => $ecran::getUrl())->values();

    // Une entrée dont le parent est fermé disparaîtrait sans rien dire.
    expect($attendues->diff([...$visibles, ...$rangees])->values()->all())->toBe([])
        ->and(count($visibles))->toBeLessThanOrEqual(22);
})->with([RoleOrganisation::Proprietaire, RoleOrganisation::Administrateur, RoleOrganisation::GestionnaireMatch, RoleOrganisation::Controleur])
    ->with([null, 'gratuit', 'pro', 'pro-max']);

test('le rôle n’est lu qu’une fois par requête, et tout changement est vu aussitôt', function () {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->avecMembre($user, RoleOrganisation::Administrateur)->create();

    DB::enableQueryLog();
    foreach (range(1, 5) as $fois) {
        expect($organisation->roleDe($user))->toBe(RoleOrganisation::Administrateur);
    }
    expect(DB::getQueryLog())->toHaveCount(1);

    $organisation->ajouterMembre($user, RoleOrganisation::Controleur);
    expect($organisation->roleDe($user))->toBe(RoleOrganisation::Controleur);

    $organisation->membres()->detach($user);
    expect($organisation->roleDe($user))->toBeNull();

    // Une autre requête repart de zéro.
    $memoire = app(Roles::class);
    app()->forgetScopedInstances();
    expect(app(Roles::class))->not->toBe($memoire);
});
