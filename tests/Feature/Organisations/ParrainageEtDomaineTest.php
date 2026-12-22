<?php

use App\Enums\Fonction;
use App\Filament\Organisateur\Pages\AccesEtVisibilite;
use App\Filament\Organisateur\Tenancy\CreerOrganisation;
use App\Filament\Plateforme\Resources\Organisations\Pages\ManageOrganisations;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\DomainePropre;
use App\Support\Organisations\Parrainage;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin)->create(['slug' => 'toumodi', 'nom' => 'Mondialito de Toumodi']);
});

test('le lien de parrainage est gardé, puis rattaché à l\'organisation créée', function () {
    $this->get(Parrainage::lien($this->organisation))->assertRedirectContains('/organisateur/register')
        ->assertCookie(Parrainage::COOKIE, $this->organisation->code_parrainage);
    $this->get('http://localhost/parrainage/inconnu99')->assertRedirect()->assertCookieMissing(Parrainage::COOKIE);

    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel('organisateur');
    Livewire::withCookie(Parrainage::COOKIE, $this->organisation->code_parrainage)->test(CreerOrganisation::class)
        ->fillForm(['nom' => 'Coupe de Bouaké', 'slug' => 'bouake', 'ville' => 'Bouaké', 'presentation' => 'Tournoi annuel de seize équipes à Bouaké.'])
        ->call('register')->assertHasNoFormErrors();

    expect(Organisation::query()->where('slug', 'bouake')->sole()->parraineePar?->is($this->organisation))->toBeTrue();
});

test('on ne se parraine pas soi-même', function () {
    $deuxieme = Organisation::factory()->avecMembre($this->admin)->create();
    Parrainage::rattacher($deuxieme, $this->admin, $this->organisation->code_parrainage);

    expect($deuxieme->fresh()->parrainee_par_id)->toBeNull();
});

test('le domaine propre sert les pages publiques une fois activé par la plateforme', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(AccesEtVisibilite::class)
        ->callAction(TestAction::make('domaine')->schemaComponent('domaine', schema: 'content'), ['domaine' => 'https://www.Tournoi-Exemple.ci/'])->assertHasNoActionErrors();
    expect($this->organisation->fresh()->domaine)->toBe('tournoi-exemple.ci');
    $this->get('http://tournoi-exemple.ci/contact')->assertNotFound();

    $this->actingAs(User::factory()->superAdmin()->create());
    Filament::setCurrentPanel('plateforme');
    Livewire::test(ManageOrganisations::class)->callTableAction('activerDomaine', $this->organisation->fresh());

    $this->get('http://tournoi-exemple.ci/')->assertOk()->assertSee('Mondialito de Toumodi');
    $this->get('http://www.tournoi-exemple.ci/contact')->assertOk();
    $this->get('http://autre-exemple.ci/contact')->assertNotFound();
});

test('un domaine de la plateforme, invalide ou déjà pris est refusé', function (string $domaine) {
    Organisation::factory()->create()->forceFill(['domaine' => 'pris.ci'])->save();
    config(['app.domaine' => 'plateforme.ci']);

    expect(fn () => DomainePropre::demander($this->organisation, $this->admin, $domaine))->toThrow(ValidationException::class);
})->with(['autre.plateforme.ci', 'plateforme.ci', 'pas un domaine', 'pris.ci', '127.0.0.1']);

test('sans la marque blanche, le domaine ne répond plus', function () {
    $this->organisation->forceFill(['domaine' => 'tournoi-exemple.ci', 'domaine_active_at' => now()])->save();
    $forfait = Forfait::query()->create(['slug' => 'mini', 'nom' => 'Mini', 'prix' => 0, 'ordre' => 9, 'fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();

    $this->get('http://tournoi-exemple.ci/contact')->assertNotFound();
});
