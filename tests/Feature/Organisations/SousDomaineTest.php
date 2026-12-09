<?php

use App\Models\Organisation;

test('le sous-domaine affiche l\'espace public de l\'organisation', function () {
    Organisation::factory()->create(['nom' => 'Mondialito de Toumodi', 'slug' => 'toumodi']);

    $this->get('http://toumodi.'.config('app.domaine').'/')
        ->assertOk()
        ->assertSee('Mondialito de Toumodi');
});

test('un sous-domaine inconnu répond 404', function () {
    $this->get('http://inconnu.'.config('app.domaine').'/')->assertNotFound();
});

test('une organisation en attente de validation n\'est pas visible du public', function () {
    Organisation::factory()->enAttente()->create(['slug' => 'en-attente']);

    $this->get('http://en-attente.'.config('app.domaine').'/')->assertNotFound();
});

test('une organisation suspendue reste consultable par le public', function () {
    Organisation::factory()->suspendue()->create(['nom' => 'Tournoi suspendu', 'slug' => 'suspendu']);

    $this->get('http://suspendu.'.config('app.domaine').'/')
        ->assertOk()
        ->assertSee('Tournoi suspendu');
});
