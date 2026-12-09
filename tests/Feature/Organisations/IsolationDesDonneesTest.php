<?php

use App\Exceptions\OrganisationNonDefinie;
use App\Models\Organisation;
use App\Support\OrganisationCourante;
use Tests\Fixtures\DonneeMetier;

beforeEach(function () {
    DonneeMetier::creerTable();

    $this->toumodi = Organisation::factory()->create();
    $this->bouake = Organisation::factory()->create();
    $this->courante = app(OrganisationCourante::class);

    $this->courante->pour($this->toumodi, fn () => DonneeMetier::create(['libelle' => 'Donnée de Toumodi']));
    $this->courante->pour($this->bouake, fn () => DonneeMetier::create(['libelle' => 'Donnée de Bouaké']));
});

test('une organisation ne voit que ses propres données', function () {
    $this->courante->definir($this->toumodi);

    expect(DonneeMetier::pluck('libelle')->all())->toBe(['Donnée de Toumodi']);
});

test('une donnée d\'une autre organisation est introuvable par son identifiant', function () {
    $donneeDeBouake = $this->courante->sansFiltre(fn () => DonneeMetier::where('organisation_id', $this->bouake->id)->first());

    $this->courante->definir($this->toumodi);

    expect(DonneeMetier::find($donneeDeBouake->id))->toBeNull();
});

test('lire des données métier sans organisation courante échoue', function () {
    DonneeMetier::count();
})->throws(OrganisationNonDefinie::class, 'Aucune organisation courante');

test('un traitement de plateforme voit les données de toutes les organisations', function () {
    expect($this->courante->sansFiltre(fn () => DonneeMetier::count()))->toBe(2);
});

test('une donnée créée reçoit l\'organisation courante', function () {
    $this->courante->definir($this->bouake);

    $donnee = DonneeMetier::create(['libelle' => 'Nouvelle']);

    expect($donnee->organisation_id)->toBe($this->bouake->id);
});

test('créer une donnée métier sans organisation courante échoue', function () {
    DonneeMetier::create(['libelle' => 'Orpheline']);
})->throws(OrganisationNonDefinie::class, 'aucune organisation courante');

test('écrire une donnée pour une autre organisation que la courante est refusé', function () {
    $this->courante->definir($this->toumodi);

    DonneeMetier::create(['libelle' => 'Intrusion', 'organisation_id' => $this->bouake->id]);
})->throws(OrganisationNonDefinie::class, 'autre organisation');

test('pour() rétablit l\'organisation précédente après le traitement', function () {
    $this->courante->definir($this->toumodi);

    $this->courante->pour($this->bouake, fn () => null);

    expect($this->courante->get()->is($this->toumodi))->toBeTrue();
});
