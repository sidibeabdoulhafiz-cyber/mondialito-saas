<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Resources\PagesLegales\PageLegaleResource;
use App\Filament\Organisateur\Resources\PagesLegales\Pages\ManagePagesLegales;
use App\Models\Organisation;
use App\Models\PageLegale;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'nom' => 'Mondialito de Toumodi', 'email' => 'contact@toumodi.test']);
});

test('sans texte enregistré, la page publique montre le texte par défaut au nom de l\'organisation', function () {
    $this->get('http://toumodi.'.config('app.domaine').'/confidentialite')->assertOk()
        ->assertSee('Politique de confidentialité')
        ->assertSee('Le site est édité par Mondialito de Toumodi', false)
        ->assertSee('mailto:contact@toumodi.test', false)
        ->assertDontSee('Mondialito Sports');

    $this->get('http://toumodi.'.config('app.domaine').'/autre-page')->assertNotFound();
});

test('l\'administrateur retrouve les trois pages et modifie son texte, nettoyé à l\'affichage', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ManagePagesLegales::class)->assertCanSeeTableRecords(
        dansOrganisation($this->organisation, fn () => PageLegale::query()->get())
    );

    expect(dansOrganisation($this->organisation, fn () => PageLegale::query()->count()))->toBe(3);

    dansOrganisation($this->organisation, fn () => PageLegale::query()->where('slug', 'cookies')->sole()
        ->update(['contenu' => '<p>Aucun cookie chez {organisation}.</p><script>alert(1)</script><a href="javascript:x" onclick="y">lien</a>']));

    $this->get('http://toumodi.'.config('app.domaine').'/cookies')->assertOk()
        ->assertSee('Aucun cookie chez Mondialito de Toumodi.', false)
        ->assertDontSee('<script>', false)
        ->assertDontSee('onclick', false)
        ->assertDontSee('javascript:', false);
});

test('un contrôleur n\'accède pas aux pages légales', function () {
    $controleur = User::factory()->create();
    $this->organisation->ajouterMembre($controleur, RoleOrganisation::Controleur);
    entrerDansLEspace($controleur, $this->organisation);

    $this->get(PageLegaleResource::getUrl(tenant: $this->organisation))->assertForbidden();
});
