<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Tenancy\CreerOrganisation;
use App\Models\Organisation;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

test('seul un super-administrateur entre dans la console plateforme', function () {
    $this->actingAs(User::factory()->create())
        ->get('/plateforme')
        ->assertForbidden();

    $this->actingAs(User::factory()->avecDoubleAuthentification()->superAdmin()->create())
        ->get('/plateforme')
        ->assertOk();
});

test('l\'accès à une organisation dépend du rôle et du statut', function (RoleOrganisation $role, StatutOrganisation $statut, bool $accesAttendu) {
    $user = User::factory()->create();
    $organisation = Organisation::factory()->create(['statut' => $statut]);
    $organisation->ajouterMembre($user, $role);

    expect($user->canAccessTenant($organisation))->toBe($accesAttendu);
})->with([
    'propriétaire' => [RoleOrganisation::Proprietaire, StatutOrganisation::Active, true],
    'administrateur' => [RoleOrganisation::Administrateur, StatutOrganisation::Active, true],
    'gestionnaire de match' => [RoleOrganisation::GestionnaireMatch, StatutOrganisation::Active, true],
    'contrôleur' => [RoleOrganisation::Controleur, StatutOrganisation::Active, true],
    'président d\'équipe' => [RoleOrganisation::PresidentEquipe, StatutOrganisation::Active, false],
    'propriétaire, organisation en attente' => [RoleOrganisation::Proprietaire, StatutOrganisation::EnAttente, true],
    'propriétaire, organisation suspendue' => [RoleOrganisation::Proprietaire, StatutOrganisation::Suspendue, false],
]);

test('un membre ouvre le back-office de son organisation', function () {
    $user = User::factory()->avecDoubleAuthentification()->create();
    $organisation = Organisation::factory()->avecMembre($user)->create();

    $this->actingAs($user)
        ->get("/organisateur/{$organisation->slug}")
        ->assertOk()
        ->assertSee($organisation->nom);
});

test('le back-office d\'une autre organisation répond 404', function () {
    $user = User::factory()->create();
    Organisation::factory()->avecMembre($user)->create();
    $autre = Organisation::factory()->create();

    $this->actingAs($user)
        ->get("/organisateur/{$autre->slug}")
        ->assertNotFound();
});

test('un organisateur crée son organisation et en devient propriétaire', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Filament::setCurrentPanel('organisateur');

    Livewire::test(CreerOrganisation::class)
        ->fillForm([
            'nom' => 'Mondialito de Toumodi',
            'slug' => 'toumodi',
            'telephone' => '0700000000',
            'ville' => 'Toumodi',
            'presentation' => 'Tournoi de quartier organisé chaque été depuis 2015.',
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $organisation = Organisation::where('slug', 'toumodi')->sole();

    expect($organisation->forfait?->slug)->toBe('gratuit');

    // Par défaut, la plateforme donne son accord ; elle peut rétablir l'ouverture immédiate (voir PortefeuilleTest).
    expect($organisation->statut)->toBe(StatutOrganisation::EnAttente)
        ->and($organisation->roleDe($user))->toBe(RoleOrganisation::Proprietaire);
});

test('l\'adresse de l\'organisation est refusée si elle est réservée, déjà prise ou mal formée', function (string $slug, string $message) {
    Organisation::factory()->create(['slug' => 'deja-pris']);
    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('organisateur');

    Livewire::test(CreerOrganisation::class)
        ->fillForm(['nom' => 'Tournoi', 'slug' => $slug])
        ->call('register')
        ->assertHasFormErrors(['slug'])
        ->assertSee($message);

    expect(Organisation::where('slug', $slug)->where('nom', 'Tournoi')->exists())->toBeFalse();
})->with([
    'réservée' => ['admin', 'Cette adresse est réservée.'],
    'déjà prise' => ['deja-pris', 'Cette adresse est déjà prise.'],
    'majuscules et espaces' => ['Mon Tournoi', 'Utilisez seulement des lettres minuscules, des chiffres et des tirets.'],
]);
