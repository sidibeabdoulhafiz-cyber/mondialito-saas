<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Tenancy\ProfilOrganisation;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Fetes;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'telephone' => '0700000000'])->fresh();
    $this->site = 'http://toumodi.'.config('app.domaine');
});

test('automatique : Noël du 15 au 31 décembre, Nouvel An du 1er au 7 janvier, rien sinon', function (string $date, ?string $decor) {
    $this->travelTo($date);
    expect(Fetes::enCours($this->organisation))->toBe($decor);
})->with([
    ['2026-12-14 23:00', null], ['2026-12-15 00:00', 'noel'], ['2026-12-31 23:00', 'noel'],
    ['2027-01-01 00:00', 'nouvel-an'], ['2027-01-07 23:00', 'nouvel-an'], ['2027-01-08 00:00', null],
]);

test('le décor ne s’affiche que sur l’accueil', function () {
    $this->travelTo('2026-12-20 10:00');
    $this->get($this->site)->assertOk()->assertSee('fete-ciel', false)->assertSee('fete-scene', false)->assertSee('Noël dans');
    $this->get($this->site.'/contact')->assertOk()->assertDontSee('fete-ciel', false);

    $this->travelTo('2027-01-02 10:00');
    $this->get($this->site)->assertSee('Bonne et heureuse année 2027', false)->assertDontSee('fete-scene', false);
});

test('l’administrateur règle les décors de son organisation, sans toucher aux autres', function () {
    $autre = Organisation::factory()->create()->fresh();
    $this->travelTo('2027-03-10 10:00');
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ProfilOrganisation::class)->assertSee('Décors de fête')
        ->fillForm(['decor_noel' => 'oui', 'decor_nouvel_an' => 'non'])->call('save')->assertHasNoFormErrors();
    expect(Fetes::enCours($this->organisation->fresh()))->toBe('noel')->and(Fetes::enCours($autre->fresh()))->toBeNull();

    $this->travelTo('2027-01-02 10:00');
    expect(Fetes::enCours($autre->fresh()))->toBe('nouvel-an');
});

test('feuille de style absente du dossier web : aucun décor plutôt qu’une page cassée', function () {
    $this->travelTo('2026-12-20 10:00');
    app()->usePublicPath(sys_get_temp_dir().'/saas-sans-fetes');
    expect(Fetes::enCours($this->organisation))->toBeNull();
});
