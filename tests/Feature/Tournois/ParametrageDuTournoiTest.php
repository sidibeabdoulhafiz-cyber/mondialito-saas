<?php

use App\Enums\FormatTournoi;
use App\Enums\RoleOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Tournois\Pages\CreateTournoi;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\Etapes;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)->create();
});

test('choisir le format Challenge charge le modèle de 24 équipes', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(CreateTournoi::class)
        ->fillForm(['nom' => 'Challenge de Noël', 'format' => FormatTournoi::Challenge])
        ->assertSchemaStateSet(['max_equipes' => 24])
        ->call('create')
        ->assertHasNoFormErrors();

    $tournoi = Tournoi::sole();

    expect($tournoi->format)->toBe(FormatTournoi::Challenge)
        ->and($tournoi->etapes)->toHaveCount(5)
        ->and(Etapes::valider($tournoi->etapes, 24)['ok'])->toBeTrue();
});

test('des étapes incohérentes ne peuvent pas être enregistrées', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(CreateTournoi::class)
        ->fillForm([
            'nom' => 'Personnalisé',
            'format' => FormatTournoi::Personnalise,
            'max_equipes' => 16,
            'etapes' => [['nom' => 'Unique', 'type' => 'auto', 'appariement' => 'tirage', 'entrantes' => ['inscrites']]],
        ])
        ->call('create')
        ->assertHasFormErrors(['etapes']);

    expect(Tournoi::count())->toBe(0);
});

test('un tableau final défini mal écrit est refusé', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(CreateTournoi::class)
        ->fillForm([
            'nom' => 'Tableau défini',
            'format' => FormatTournoi::PoulesEtPhaseFinale,
            'max_equipes' => 16,
            'equipes_par_poule' => 4,
            'qualifies_par_poule' => 2,
            'systeme_croisement' => 'personnalise',
            'tableau_final.premier' => '1A-2B, 1B-2A, 1C-2D',
        ])
        ->call('create')
        ->assertHasFormErrors(['tableau_final.premier']);
});

test('le règlement de la compétition est enregistré', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(CreateTournoi::class)
        ->fillForm([
            'nom' => 'Tour par tour',
            'format' => FormatTournoi::TourParTour,
            'max_equipes' => 24,
            'regle_impair' => 'repechage',
            'regle_nul' => 'criteres',
            // Répéteur simple : chaque ligne porte son critère.
            'criteres' => [['critere' => 'fair_play'], ['critere' => 'tirage_au_sort']],
            'bareme_fair_play' => ['jaune' => 2, 'jaune_rouge' => 4, 'rouge' => 5],
            'regles_phases' => [['phase' => 'tour_1', 'mode' => 'propres', 'criteres' => ['buts_marques']]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Tournoi::sole())->toMatchArray([
        'regle_impair' => 'repechage',
        'regle_nul' => 'criteres',
        'criteres' => ['fair_play', 'tirage_au_sort'],
        'bareme_fair_play' => ['jaune' => 2, 'jaune_rouge' => 4, 'rouge' => 5],
    ])->and(array_values(Tournoi::sole()->regles_phases)[0]['phase'])->toBe('tour_1');
});

test('un Challenge prêt peut ouvrir ses inscriptions', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->challenge()->create());

    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::Ouvert));

    expect($tournoi->fresh()->statut)->toBe(StatutTournoi::Ouvert);
});

test('ouvrir les inscriptions vérifie les étapes et le tableau défini', function (array $attributs, string $raison) {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create($attributs));

    try {
        dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::Ouvert));
        $this->fail('L\'ouverture aurait dû être refusée.');
    } catch (RegleTournoiEnfreinte $exception) {
        expect(implode(' ', $exception->raisons))->toContain($raison);
    }
})->with([
    'Challenge à 16 équipes' => [['format' => FormatTournoi::Challenge, 'max_equipes' => 16, 'equipes_par_poule' => null, 'qualifies_par_poule' => null, 'etapes' => Etapes::challenge24()], 'Configuration incohérente pour 16 équipes'],
    'Personnalisé sans étapes' => [['format' => FormatTournoi::Personnalise, 'max_equipes' => 8, 'equipes_par_poule' => null, 'qualifies_par_poule' => null], 'Ajoutez au moins une étape.'],
    'tableau défini avec une poule inexistante' => [['systeme_croisement' => 'personnalise', 'tableau_final' => ['premier' => '1A-2F, 1B-2A', 'suivants' => ['1-2']]], 'Places inconnues pour ce tournoi : 2F'],
]);

test('les étapes se figent à l\'ouverture, le règlement au démarrage', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->challenge()->create());
    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::Ouvert));

    dansOrganisation($this->organisation, fn () => $tournoi->update(['criteres' => ['victoires']]));
    expect($tournoi->fresh()->criteres)->toBe(['victoires']);

    expect(fn () => dansOrganisation($this->organisation, fn () => $tournoi->update(['etapes' => []])))
        ->toThrow(RegleTournoiEnfreinte::class, 'Le format du tournoi est figé');

    $tournoi->refresh();
    dansOrganisation($this->organisation, fn () => $tournoi->changerStatut(StatutTournoi::EnCours));

    expect(fn () => dansOrganisation($this->organisation, fn () => $tournoi->update(['regle_nul' => 'criteres'])))
        ->toThrow(RegleTournoiEnfreinte::class, 'Le règlement de la compétition est figé');
});

test('changer la date de début affiche « Reporté » avec le motif, revenir au jour d\'origine l\'efface', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['date_debut' => '2027-03-01', 'date_fin' => '2027-03-10']));

    dansOrganisation($this->organisation, fn () => $tournoi->update(['date_debut' => '2027-03-15', 'motif_report' => 'demande de la mairie']));

    expect($tournoi->date_debut_initiale->toDateString())->toBe('2027-03-01')
        ->and($tournoi->changementDate()['texte'])->toStartWith('Reporté au 15 mars 2027')->toEndWith('demande de la mairie');

    dansOrganisation($this->organisation, fn () => $tournoi->update(['date_debut' => '2027-02-20']));
    expect($tournoi->changementDate()['texte'])->toStartWith('Avancé au 20 février 2027');

    dansOrganisation($this->organisation, fn () => $tournoi->update(['date_debut' => '2027-03-01']));
    expect($tournoi->changementDate())->toBeNull()
        ->and($tournoi->motif_report)->toBeNull();
});

test('un seul tournoi actif par organisation, sans toucher aux autres organisations', function () {
    $autre = Organisation::factory()->create();
    $leur = dansOrganisation($autre, fn () => Tournoi::factory()->statut(StatutTournoi::Ouvert)->create(['mis_en_avant' => true]));
    [$premier, $second] = dansOrganisation($this->organisation, fn () => Tournoi::factory()->count(2)->statut(StatutTournoi::Ouvert)->create());

    dansOrganisation($this->organisation, fn () => $premier->update(['mis_en_avant' => true]));
    dansOrganisation($this->organisation, fn () => $second->update(['mis_en_avant' => true]));

    expect($premier->fresh()->mis_en_avant)->toBeFalse()
        ->and($second->fresh()->mis_en_avant)->toBeTrue()
        ->and($leur->fresh()->mis_en_avant)->toBeTrue()
        ->and(dansOrganisation($this->organisation, fn () => Tournoi::actif())->is($second))->toBeTrue();
});

test('sans mise en avant, le tournoi actif est celui en cours avant celui ouvert', function () {
    dansOrganisation($this->organisation, fn () => Tournoi::factory()->statut(StatutTournoi::Ouvert)->create(['date_debut' => '2027-06-01']));
    $enCours = dansOrganisation($this->organisation, fn () => Tournoi::factory()->statut(StatutTournoi::EnCours)->create(['date_debut' => '2027-01-01']));
    dansOrganisation($this->organisation, fn () => Tournoi::factory()->create());

    expect(dansOrganisation($this->organisation, fn () => Tournoi::actif())->is($enCours))->toBeTrue();
});
