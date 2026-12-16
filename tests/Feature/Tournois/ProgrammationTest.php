<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\Pages\ListRencontres;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Programmation;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);

    // 4 équipes, une poule : 6 matchs en 3 journées de 2 matchs.
    $this->tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);

        return $tournoi;
    });
});

function matchsDuTournoi(Tournoi $tournoi)
{
    return dansOrganisation($tournoi->organisation, fn () => $tournoi->rencontres()->orderBy('id')->get());
}

test('les matchs sont programmés dans l\'ordre des journées, une équipe au plus une fois par jour', function () {
    // Le 2 janvier 2027 est un samedi.
    $resultat = dansOrganisation($this->organisation, fn () => Programmation::programmer(matchsDuTournoi($this->tournoi), '2027-01-02', '2027-01-31', [6, 7], ['15h', '17:00']));

    $matchs = matchsDuTournoi($this->tournoi);

    expect($resultat)->toBe(['programmes' => 6, 'restants' => 0])
        ->and($matchs->map(fn (Rencontre $r) => $r->date_heure->format('Y-m-d H:i'))->all())->toBe([
            '2027-01-02 15:00', '2027-01-02 17:00',
            '2027-01-03 15:00', '2027-01-03 17:00',
            '2027-01-09 15:00', '2027-01-09 17:00',
        ]);
});

test('plusieurs terrains : plusieurs matchs à la même heure, jamais deux pour la même équipe', function () {
    $resultat = dansOrganisation($this->organisation, fn () => Programmation::programmer(matchsDuTournoi($this->tournoi), '2027-01-02', '2027-01-02', [6],
        ['15:00', '17:00', '19:00'], ['Terrain A', 'Terrain B'], unMatchParJour: false));

    $matchs = matchsDuTournoi($this->tournoi);

    expect($resultat['programmes'])->toBe(6)
        ->and($matchs->pluck('terrain')->unique()->sort()->values()->all())->toBe(['Terrain A', 'Terrain B']);

    $matchs->groupBy(fn (Rencontre $r) => $r->date_heure->format('H:i'))->each(function ($memeHeure): void {
        $equipes = $memeHeure->flatMap(fn (Rencontre $r) => [$r->equipe_domicile_id, $r->equipe_exterieur_id]);
        expect($equipes->unique()->count())->toBe($equipes->count());
    });
});

test('pas assez de créneaux : les matchs restants sont signalés', function () {
    $resultat = dansOrganisation($this->organisation, fn () => Programmation::programmer(matchsDuTournoi($this->tournoi), '2027-01-02', '2027-01-02', [6], ['15:00']));

    expect($resultat)->toBe(['programmes' => 1, 'restants' => 5]);
});

test('heures et jours sont vérifiés', function () {
    expect(fn () => dansOrganisation($this->organisation, fn () => Programmation::programmer(matchsDuTournoi($this->tournoi), '2027-01-02', '2027-01-31', [6], ['midi'])))
        ->toThrow(RegleTournoiEnfreinte::class, 'Indiquez au moins une heure de match')
        ->and(fn () => dansOrganisation($this->organisation, fn () => Programmation::programmer(matchsDuTournoi($this->tournoi), '2027-01-02', '2027-01-31', [], ['15:00'])))
        ->toThrow(RegleTournoiEnfreinte::class, 'Cochez au moins un jour de match.')
        ->and(fn () => dansOrganisation($this->organisation, fn () => Programmation::programmer(matchsDuTournoi($this->tournoi), '2027-01-31', '2027-01-02', [6], ['15:00'])))
        ->toThrow(RegleTournoiEnfreinte::class, 'Le dernier jour doit venir après le premier.');
});

test('depuis la liste des matchs : les matchs à venir sans date du tournoi sont programmés', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListRencontres::class)
        ->callAction('programmerEnMasse', [
            'tournoi' => $this->tournoi->id,
            'du' => '2027-01-02', 'au' => '2027-01-31',
            'jours' => [6, 7], 'heures' => ['15:00', '17:00'], 'terrains' => ['Stade municipal'],
            'unMatchParJour' => true,
        ])
        ->assertNotified('6 matchs programmés.');

    expect(matchsDuTournoi($this->tournoi)->every(fn (Rencontre $r) => $r->date_heure !== null && $r->terrain === 'Stade municipal'))->toBeTrue();
});
