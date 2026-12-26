<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Resources\Annonces\Pages\ManageAnnonces;
use App\Models\Annonce;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    // Rubrique fermée par défaut : ouverte ici pour vérifier qu'elle marche encore.
    config(['app.actualites' => true]);
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');
});

test('l\'organisateur publie une annonce de sponsor, affichée et comptée au clic', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ManageAnnonces::class)
        ->callAction('create', ['titre' => 'Orange Money partenaire', 'annonceur' => 'Orange', 'lien' => 'https://example.com/orange',
            'libelle_bouton' => 'Découvrir', 'emplacements' => ['accueil'], 'est_active' => true, 'ordre' => 0])
        ->assertHasNoActionErrors();

    $annonce = dansOrganisation($this->organisation, fn () => Annonce::query()->sole());
    dansOrganisation($this->organisation, fn () => Annonce::query()->create(['titre' => 'Fini', 'emplacements' => ['accueil'], 'fin_at' => now()->subDay()]));

    $this->get($this->site.'/')->assertOk()->assertSee('Orange Money partenaire')->assertSee('/annonce/'.$annonce->ulid)->assertDontSee('Fini');
    $this->get($this->site.'/actualites')->assertDontSee('Orange Money partenaire');
    $this->get($this->site.'/annonce/'.$annonce->ulid)->assertRedirect('https://example.com/orange');

    expect($annonce->fresh()->clics)->toBe(1);
});

test('sans la fonction dans le forfait, ni page ni annonce', function () {
    dansOrganisation($this->organisation, fn () => Annonce::query()->create(['titre' => 'Orange', 'lien' => 'https://example.com', 'emplacements' => ['accueil']]));
    $forfait = Forfait::query()->create(['slug' => 'base', 'nom' => 'Base', 'fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ManageAnnonces::class)->assertForbidden();
    $this->get($this->site.'/')->assertDontSee('Orange');
});
