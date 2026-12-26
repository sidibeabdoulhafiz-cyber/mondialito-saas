<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Resources\Actualites\Pages\CreateActualite;
use App\Models\Actualite;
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

test('l\'organisateur rédige une actualité, publiée sur son site', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(CreateActualite::class)
        ->fillForm(['titre' => 'La finale à Toumodi', 'resume' => 'Rendez-vous dimanche.', 'contenu' => "## Programme\n\nCoup d’envoi à **16 h**.", 'categorie' => 'Tournois', 'mots_cles' => 'finale, Finale, U17'])
        ->call('create')->assertHasNoFormErrors();

    $actualite = dansOrganisation($this->organisation, fn () => Actualite::query()->sole());
    expect($actualite->slug)->toBe('la-finale-a-toumodi')->and($actualite->mots_cles)->toBe('finale, U17')
        ->and($actualite->user_id)->toBe($this->admin->id)->and($actualite->published_at)->not->toBeNull();

    $this->get($this->site.'/')->assertOk()->assertSee('La finale à Toumodi');
    $this->get($this->site.'/actualites?categorie=Tournois')->assertOk()->assertSee('La finale à Toumodi')->assertSee('Rendez-vous dimanche.');
    $this->get($this->site.'/actualites/la-finale-a-toumodi')->assertOk()
        ->assertSee('<h2>Programme</h2>', false)->assertSee('<strong>16 h</strong>', false);
});

test('une actualité non publiée ou programmée reste cachée, et le HTML saisi est neutralisé', function () {
    dansOrganisation($this->organisation, function () {
        Actualite::query()->create(['titre' => 'Brouillon', 'contenu' => 'x', 'est_publie' => false]);
        Actualite::query()->create(['titre' => 'Demain', 'contenu' => 'x', 'published_at' => now()->addDay()]);
        Actualite::query()->create(['titre' => 'Piège', 'contenu' => '<script>alert(1)</script> [lien](javascript:alert(1))']);
    });

    $this->get($this->site.'/actualites/brouillon')->assertNotFound();
    $this->get($this->site.'/actualites/demain')->assertNotFound();
    $this->get($this->site.'/actualites')->assertDontSee('Brouillon')->assertDontSee('Demain');
    $this->get($this->site.'/actualites/piege')->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('javascript:alert', false);
});
