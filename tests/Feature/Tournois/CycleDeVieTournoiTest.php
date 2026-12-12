<?php

use App\Enums\ChoixRepechage;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Organisation;
use App\Models\Tournoi;

beforeEach(function () {
    $this->organisation = Organisation::factory()->create();
});

function tournoiDe(Organisation $organisation, array $attributs = []): Tournoi
{
    return dansOrganisation($organisation, fn () => Tournoi::factory()->create($attributs));
}

test('un nouveau tournoi est un brouillon invisible du public', function () {
    $tournoi = tournoiDe($this->organisation);

    expect($tournoi->statut)->toBe(StatutTournoi::Brouillon)
        ->and(dansOrganisation($this->organisation, fn () => Tournoi::publics()->count()))->toBe(0);
});

test('ouvrir les inscriptions fige le format et date l\'ouverture', function () {
    $tournoi = tournoiDe($this->organisation);

    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::Ouvert));

    expect($tournoi->fresh()->statut)->toBe(StatutTournoi::Ouvert)
        ->and($tournoi->fresh()->ouvert_at)->not->toBeNull();
});

test('un format incomplet empêche d\'ouvrir les inscriptions', function (array $attributs, string $raison) {
    $tournoi = tournoiDe($this->organisation, $attributs);

    try {
        dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::Ouvert));
        $this->fail('L\'ouverture aurait dû être refusée.');
    } catch (RegleTournoiEnfreinte $exception) {
        expect(implode(' ', $exception->raisons))->toContain($raison);
    }

    expect($tournoi->fresh()->statut)->toBe(StatutTournoi::Brouillon);
})->with([
    'sans date de début' => [['date_debut' => null], 'date de début'],
    'sans système de croisement' => [['systeme_croisement' => null], 'système de croisement'],
    'repêchage nécessaire mais non choisi' => [['max_equipes' => 20, 'qualifies_par_poule' => 1, 'choix_repechage' => null], 'repêcher'],
    'tableau impossible' => [['max_equipes' => 7, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 3, 'choix_repechage' => ChoixRepechage::MeilleursSuivants], 'Pas assez d’équipes classées'],
]);

test('démarrer un brouillon exige aussi un format complet', function () {
    $tournoi = tournoiDe($this->organisation, ['systeme_croisement' => null]);

    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::EnCours));
})->throws(RegleTournoiEnfreinte::class, 'format doit être complet');

test('un repêchage choisi alors qu\'il n\'est pas nécessaire est effacé à l\'ouverture', function () {
    $tournoi = tournoiDe($this->organisation, ['choix_repechage' => ChoixRepechage::Tirage]);

    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::Ouvert));

    expect($tournoi->fresh()->choix_repechage)->toBeNull();
});

test('le format ne peut plus changer après l\'ouverture', function () {
    $tournoi = tournoiDe($this->organisation);
    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::Ouvert));

    dansOrganisation($this->organisation, fn () => $tournoi->update(['max_equipes' => 32]));
})->throws(RegleTournoiEnfreinte::class, 'figé');

test('après l\'ouverture, les informations hors format restent modifiables', function () {
    $tournoi = tournoiDe($this->organisation);
    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::Ouvert));

    dansOrganisation($this->organisation, fn () => $tournoi->update(['lieu' => 'Stade municipal']));

    expect($tournoi->fresh()->lieu)->toBe('Stade municipal');
});

test('le cycle de vie refuse les retours en arrière', function (StatutTournoi $depuis, StatutTournoi $vers) {
    $tournoi = tournoiDe($this->organisation, ['statut' => $depuis]);

    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut($vers));
})->with([
    'ouvert vers brouillon' => [StatutTournoi::Ouvert, StatutTournoi::Brouillon],
    'annulé vers ouvert' => [StatutTournoi::Annule, StatutTournoi::Ouvert],
    'terminé vers annulé' => [StatutTournoi::Termine, StatutTournoi::Annule],
    'brouillon vers terminé' => [StatutTournoi::Brouillon, StatutTournoi::Termine],
])->throws(RegleTournoiEnfreinte::class, 'ne peut pas passer');

test('un tournoi terminé peut être remis en cours pour corriger un résultat', function () {
    $tournoi = tournoiDe($this->organisation, ['statut' => StatutTournoi::Termine]);

    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::EnCours));

    expect($tournoi->fresh()->statut)->toBe(StatutTournoi::EnCours);
});

test('l\'adresse d\'un tournoi est unique dans son organisation, pas entre organisations', function () {
    $autre = Organisation::factory()->create();

    $premier = tournoiDe($this->organisation, ['nom' => 'Coupe de la Paix']);
    $second = tournoiDe($this->organisation, ['nom' => 'Coupe de la Paix']);
    $ailleurs = tournoiDe($autre, ['nom' => 'Coupe de la Paix']);

    expect($premier->slug)->toBe('coupe-de-la-paix')
        ->and($second->slug)->toBe('coupe-de-la-paix-2')
        ->and($ailleurs->slug)->toBe('coupe-de-la-paix');
});

test('renommer un tournoi ne change pas son adresse', function () {
    $tournoi = tournoiDe($this->organisation, ['nom' => 'Coupe de la Paix']);

    dansOrganisation($this->organisation, fn () => $tournoi->update(['nom' => 'Coupe de la Paix 2027']));

    expect($tournoi->fresh()->slug)->toBe('coupe-de-la-paix');
});
