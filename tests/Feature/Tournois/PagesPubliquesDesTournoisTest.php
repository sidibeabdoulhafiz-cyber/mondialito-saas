<?php

use App\Enums\StatutTournoi;
use App\Models\Organisation;
use App\Models\Tournoi;

beforeEach(function () {
    $this->organisation = Organisation::factory()->create(['slug' => 'toumodi']);
    $this->adresse = 'http://toumodi.'.config('app.domaine');
});

function tournoiPublie(Organisation $organisation, string $nom, StatutTournoi $statut): Tournoi
{
    return dansOrganisation($organisation, fn () => Tournoi::factory()->statut($statut)->create(['nom' => $nom]));
}

test('l\'accueil liste les tournois publics de l\'organisation, ni brouillons ni annulés', function () {
    tournoiPublie($this->organisation, 'Coupe ouverte', StatutTournoi::Ouvert);
    tournoiPublie($this->organisation, 'Coupe en cours', StatutTournoi::EnCours);
    tournoiPublie($this->organisation, 'Coupe en préparation', StatutTournoi::Brouillon);
    tournoiPublie($this->organisation, 'Coupe annulée', StatutTournoi::Annule);
    tournoiPublie(Organisation::factory()->create(), 'Coupe d\'ailleurs', StatutTournoi::Ouvert);

    $this->get($this->adresse.'/')
        ->assertOk()
        ->assertSeeInOrder(['Coupe en cours', 'Coupe ouverte'])
        ->assertDontSee('Coupe en préparation')
        ->assertDontSee('Coupe annulée')
        ->assertDontSee('Coupe d\'ailleurs');
});

test('la page d\'un tournoi public est accessible par son adresse', function () {
    $tournoi = tournoiPublie($this->organisation, 'Coupe de la Paix', StatutTournoi::Ouvert);

    $this->get($this->adresse.'/tournois/'.$tournoi->slug)
        ->assertOk()
        ->assertSee('Coupe de la Paix')
        ->assertSee('Inscriptions ouvertes');
});

test('la page d\'un tournoi non public répond 404', function (StatutTournoi $statut) {
    $tournoi = tournoiPublie($this->organisation, 'Coupe cachée', $statut);

    $this->get($this->adresse.'/tournois/'.$tournoi->slug)->assertNotFound();
})->with([StatutTournoi::Brouillon, StatutTournoi::Annule]);

test('le tournoi d\'une autre organisation est introuvable sur ce sous-domaine', function () {
    $ailleurs = tournoiPublie(Organisation::factory()->create(), 'Coupe d\'ailleurs', StatutTournoi::Ouvert);

    $this->get($this->adresse.'/tournois/'.$ailleurs->slug)->assertNotFound();
});
