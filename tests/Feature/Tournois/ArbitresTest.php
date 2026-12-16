<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Arbitres\Pages\ManageArbitres;
use App\Filament\Organisateur\Resources\Rencontres\Pages\FeuilleDuMatch;
use App\Filament\Organisateur\Resources\Rencontres\Pages\ListRencontres;
use App\Models\Arbitre;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->controleur = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->controleur, RoleOrganisation::Controleur);

    $this->rencontre = dansOrganisation($this->organisation, function () {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);

        return $tournoi->rencontres()->orderBy('id')->first();
    });
});

test('l\'organisation ajoute un arbitre et le désigne sur un match', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ManageArbitres::class)
        ->callAction('create', ['prenom' => 'Moussa', 'nom' => 'Traoré', 'telephone' => '07 12 34 56 78', 'est_actif' => true])
        ->assertHasNoActionErrors();

    $arbitre = Arbitre::sole();
    expect($arbitre->organisation_id)->toBe($this->organisation->id);

    Livewire::test(ListRencontres::class)
        ->callTableAction('programmer', $this->rencontre, ['date_heure' => '2027-01-09 15:00', 'terrain' => 'Stade municipal', 'arbitre_id' => $arbitre->id])
        ->assertNotified('Match programmé.');

    expect($this->rencontre->fresh()->arbitre_id)->toBe($arbitre->id);

    Livewire::test(FeuilleDuMatch::class, ['record' => $this->rencontre->ulid])
        ->assertSee('Arbitre : Moussa Traoré');
});

test('un arbitre désactivé ou d\'une autre organisation n\'est pas désignable', function () {
    $inactif = dansOrganisation($this->organisation, fn () => Arbitre::factory()->create(['est_actif' => false]));
    $autre = dansOrganisation(Organisation::factory()->create(), fn () => Arbitre::factory()->create());

    foreach ([$inactif, $autre] as $arbitre) {
        expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::programmer($this->rencontre->fresh(), '2027-01-09 15:00', null, $arbitre->id)))
            ->toThrow(RegleTournoiEnfreinte::class, 'Choisissez un arbitre disponible de l’organisation.');
    }
});

test('un arbitre qui a arbitré ne se supprime pas ; le contrôleur ne gère pas les arbitres', function () {
    $arbitre = dansOrganisation($this->organisation, fn () => Arbitre::factory()->create());
    $neuf = dansOrganisation($this->organisation, fn () => Arbitre::factory()->create());
    dansOrganisation($this->organisation, fn () => Resultats::programmer($this->rencontre->fresh(), '2027-01-09 15:00', null, $arbitre->id));

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageArbitres::class)
        ->assertTableActionHidden('delete', $arbitre)
        ->assertTableActionVisible('delete', $neuf);

    entrerDansLEspace($this->controleur, $this->organisation);
    Livewire::test(ManageArbitres::class)
        ->assertActionHidden('create')
        ->assertTableActionHidden('edit', $arbitre)
        ->assertCanSeeTableRecords([$arbitre, $neuf]);
});
