<?php

use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Models\Organisation;
use App\Models\Tournoi;

beforeEach(function () {
    $this->organisation = Organisation::factory()->create(['slug' => 'toumodi']);
    $this->adresse = 'http://toumodi.'.config('app.domaine');
});

function pageCommentSeJoue(Organisation $organisation, Closure $fabrique): Tournoi
{
    return dansOrganisation($organisation, fn () => $fabrique(Tournoi::factory()->statut(StatutTournoi::Ouvert)));
}

test('la page d\'un tournoi mène à « Comment se joue le tournoi »', function () {
    $tournoi = pageCommentSeJoue($this->organisation, fn ($fabrique) => $fabrique->create());

    $this->get($this->adresse.'/tournois/'.$tournoi->slug)
        ->assertOk()
        ->assertSee('/tournois/'.$tournoi->slug.'/comment-se-joue');
});

test('poules : les poules prévues, les places libres et le tableau final jusqu\'à la finale', function () {
    $tournoi = pageCommentSeJoue($this->organisation, fn ($fabrique) => $fabrique->avecRepechage()->create(['systeme_croisement' => SystemeCroisement::Rotation]));

    $this->get($this->adresse.'/tournois/'.$tournoi->slug.'/comment-se-joue')
        ->assertOk()
        ->assertSee('5 poule(s) pour 20 équipes au maximum')
        ->assertSee('3 place(s) à compléter, par meilleurs suivants')
        ->assertSeeInOrder(['Quarts de finale', 'Demi-finales', 'Finale'])
        ->assertSee('1er quart de finale : 1er A – Repêché 3');
});

test('tableau défini : les matchs numérotés QF1, puis les vainqueurs', function () {
    $tournoi = pageCommentSeJoue($this->organisation, fn ($fabrique) => $fabrique->tableauDefini()->create());

    $this->get($this->adresse.'/tournois/'.$tournoi->slug.'/comment-se-joue')
        ->assertOk()
        ->assertSee('QF1 : 1er A – 2e B')
        ->assertSee('DF1 : Vainqueur QF1 – Vainqueur QF3');
});

test('Challenge : le parcours par étapes, la qualification directe et les règles standard', function () {
    $tournoi = pageCommentSeJoue($this->organisation, fn ($fabrique) => $fabrique->challenge()->create(['petite_finale' => true]));

    $this->get($this->adresse.'/tournois/'.$tournoi->slug.'/comment-se-joue')
        ->assertOk()
        ->assertSeeInOrder(['Premier tour', 'Barrages', 'Quarts de finale', 'Demi-finales', 'Finale', 'Match pour la 3e place'])
        ->assertSee('les 4 meilleurs vainqueurs', false)
        ->assertSee('Match nul : tirs au but.', false);
});

test('tour par tour : le parcours prévu et la règle du nombre impair', function () {
    $tournoi = pageCommentSeJoue($this->organisation, fn ($fabrique) => $fabrique->tourParTour(24)->create());

    $this->get($this->adresse.'/tournois/'.$tournoi->slug.'/comment-se-joue')
        ->assertOk()
        ->assertSee('Barrage pour la finale')
        ->assertSee('Nombre impair : une équipe est exemptée par tirage au sort.', false);
});

test('la page d\'un tournoi non public répond 404', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create());

    $this->get($this->adresse.'/tournois/'.$tournoi->slug.'/comment-se-joue')->assertNotFound();
});
