<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Actualites\ActualiteResource;
use App\Models\Actualite;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Models\Vote;

beforeEach(function () {
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');
    [$this->coupe, $this->autre] = dansOrganisation($this->organisation, fn (): array => [
        Tournoi::factory()->create(['statut' => StatutTournoi::EnCours, 'nom' => 'Coupe des quartiers']),
        Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'nom' => 'Coupe des vacances']),
    ]);
});

test('l’accueil range les tournois par état, sans « Tournoi actif » ni actualités', function () {
    dansOrganisation($this->organisation, fn () => Actualite::query()->create(['titre' => 'Ancien article', 'contenu' => 'x', 'a_la_une' => true]));

    $this->get($this->site.'/')->assertOk()
        ->assertSeeInOrder(['En cours', 'Coupe des quartiers', 'Inscriptions ouvertes', 'Coupe des vacances'])
        ->assertDontSee('Tournoi actif')->assertDontSee('Actualités')->assertDontSee('Ancien article')->assertDontSee('Nouveaux articles');
});

test('la rubrique actualités est fermée partout, et ses articles restent en base', function () {
    dansOrganisation($this->organisation, fn () => Actualite::query()->create(['titre' => 'Ancien article', 'contenu' => 'x']));

    foreach (['/actualites', '/actualites/ancien-article', '/actualites/flux.xml', '/visuels/actualite/ancien-article/lien.jpg'] as $adresse) {
        $this->get($this->site.$adresse)->assertNotFound();
    }

    $this->get($this->site.'/sitemap.xml')->assertOk()->assertDontSee('actualites');
    entrerDansLEspace($this->admin, $this->organisation);
    expect(ActualiteResource::canViewAny())->toBeFalse()->and(dansOrganisation($this->organisation, fn () => Actualite::query()->count()))->toBe(1);
});

test('sur la page d’un tournoi, le menu est celui de ce tournoi', function () {
    dansOrganisation($this->organisation, fn () => Vote::query()->create(['titre' => 'Meilleur joueur', 'est_publie' => true, 'tournoi_id' => $this->autre->id])
        ->candidats()->createMany([['nom' => 'Awa'], ['nom' => 'Koffi']]));
    $page = '/tournois/'.$this->coupe->slug;

    $this->get($this->site.$page)->assertOk()
        ->assertSee('href="'.$page.'/statistiques"', false)->assertSee('Tous les tournois')
        // Le vote de l'autre tournoi n'entre pas dans ce menu.
        ->assertDontSee($page.'#votes', false)->assertDontSee('href="/votes"', false)->assertDontSee('href="/palmares"', false);
    $this->get($this->site.'/tournois/'.$this->autre->slug)->assertSee('/tournois/'.$this->autre->slug.'#votes', false);
    $this->get($this->site.'/')->assertSee('href="/votes"', false)->assertDontSee('Tous les tournois');
});

test('sans diapositive, le carrousel de l’accueil montre les matchs publiés des tournois publics', function () {
    dansOrganisation($this->organisation, function () {
        $brouillon = Tournoi::factory()->create(['nom' => 'Tournoi secret']);

        foreach ([[$this->coupe, 'Lions', true], [$this->coupe, 'Cachés', false], [$brouillon, 'Secrets', true]] as [$tournoi, $nom, $publie]) {
            [$a, $b] = Equipe::factory()->inscrite()->count(2)->sequence(['nom' => $nom.' A'], ['nom' => $nom.' B'])->create(['tournoi_id' => $tournoi->id]);
            Rencontre::factory()->create(['tournoi_id' => $tournoi->id, 'equipe_domicile_id' => $a->id, 'equipe_exterieur_id' => $b->id])
                ->forceFill(['statut' => StatutRencontre::EnCours, 'score_domicile' => 1, 'score_exterieur' => 0, 'est_publie' => $publie])->save();
        }
    });

    $this->get($this->site.'/')->assertOk()->assertSee('Lions A')->assertSee('En direct')->assertDontSee('Cachés A')->assertDontSee('Secrets A');
});

test('chaque page publique a son bandeau de couleur', function (string $adresse) {
    $this->get($this->site.str_replace('{coupe}', $this->coupe->slug, $adresse))->assertOk()->assertSee('<section class="nuit', false)->assertSee('css/site.css', false);
})->with(['/', '/tournois/{coupe}', '/tournois/{coupe}/statistiques', '/tournois/{coupe}/comment-se-joue', '/billets', '/votes', '/palmares', '/historique', '/statistiques', '/guide', '/contact', '/confidentialite', '/cookies']);

test('les espaces de gestion portent la charte, celle de l’organisation quand on est chez elle', function () {
    foreach (['organisateur', 'plateforme', 'espace'] as $espace) {
        $this->get('http://'.config('app.domaine').'/'.$espace.'/login')->assertOk()->assertSee('css/espaces.css', false)->assertSee('--nuit: '.config('marque.couleurs.nuit'), false);
    }

    $this->organisation->forceFill(['couleur' => '#BE1428'])->save();
    $this->actingAs($this->admin)->get('http://'.config('app.domaine').'/organisateur/toumodi')->assertOk()
        ->assertSee('--vif: #BE1428', false)->assertSeeInOrder(['Tournois', 'Équipes', 'Billets, votes et argent', 'Page publique et communication', 'Réglages']);
});
