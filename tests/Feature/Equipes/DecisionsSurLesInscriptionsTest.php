<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Equipes\Pages\ListEquipes;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)->create();
    $this->tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create([
        'statut' => StatutTournoi::Ouvert,
        'max_equipes' => 4,
        'equipes_par_poule' => 4,
        'qualifies_par_poule' => 2,
        'montant_inscription' => 0,
    ]));
    $this->equipe = dansOrganisation($this->organisation, fn () => Equipe::factory()->create(['tournoi_id' => $this->tournoi->id]));
});

test('l\'organisation inscrit une équipe en attente', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListEquipes::class)
        ->assertCanSeeTableRecords([$this->equipe])
        ->callTableAction('inscrire', $this->equipe);

    expect($this->equipe->fresh()->statut)->toBe(StatutEquipe::Inscrite)
        ->and($this->equipe->fresh()->decision_at)->not->toBeNull();
});

test('inscrire une équipe payante demande de confirmer les frais reçus', function () {
    dansOrganisation($this->organisation, fn () => $this->tournoi->update(['montant_inscription' => 15000]));
    entrerDansLEspace($this->admin, $this->organisation);

    $page = Livewire::test(ListEquipes::class)->mountTableAction('inscrire', $this->equipe);

    expect($this->equipe->fresh()->statut)->toBe(StatutEquipe::EnAttente);

    $page->callMountedTableAction();

    expect($this->equipe->fresh()->statut)->toBe(StatutEquipe::Inscrite);
});

test('un refus garde son motif', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListEquipes::class)
        ->callTableAction('refuser', $this->equipe, ['motif' => 'Dossier incomplet.']);

    expect($this->equipe->fresh()->statut)->toBe(StatutEquipe::Refusee)
        ->and($this->equipe->fresh()->motif_refus)->toBe('Dossier incomplet.');
});

test('seule une équipe inscrite se disqualifie', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListEquipes::class)->assertTableActionHidden('disqualifier', $this->equipe);

    $this->equipe->changerStatut(StatutEquipe::Inscrite);

    Livewire::test(ListEquipes::class)->callTableAction('disqualifier', $this->equipe);

    expect($this->equipe->fresh()->statut)->toBe(StatutEquipe::Disqualifiee);
});

test('une équipe refusée ne revient pas si le tournoi est complet', function () {
    dansOrganisation($this->organisation, function (): void {
        $this->equipe->changerStatut(StatutEquipe::Refusee);
        Equipe::factory()->count(4)->inscrite()->create(['tournoi_id' => $this->tournoi->id]);

        expect(fn () => $this->equipe->fresh()->changerStatut(StatutEquipe::Inscrite))
            ->toThrow(RegleTournoiEnfreinte::class, 'Le tournoi est complet : 4 équipes au maximum.');
    });
});

test('les inscriptions ne changent plus une fois le tournoi terminé', function () {
    dansOrganisation($this->organisation, function (): void {
        $this->tournoi->forceFill(['statut' => StatutTournoi::Termine])->saveQuietly();

        expect(fn () => $this->equipe->fresh()->changerStatut(StatutEquipe::Inscrite))
            ->toThrow(RegleTournoiEnfreinte::class, 'Le tournoi est terminé : les inscriptions ne changent plus.');
    });
});

test('inscrire la sélection en une fois', function () {
    $autre = dansOrganisation($this->organisation, fn () => Equipe::factory()->create(['tournoi_id' => $this->tournoi->id]));
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListEquipes::class)
        ->callTableBulkAction('inscrireLaSelection', [$this->equipe, $autre]);

    expect(Equipe::where('statut', StatutEquipe::Inscrite)->count())->toBe(2);
});

test('un gestionnaire de match voit les équipes sans décider', function () {
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);
    entrerDansLEspace($gestionnaire, $this->organisation);

    Livewire::test(ListEquipes::class)
        ->assertCanSeeTableRecords([$this->equipe])
        ->assertTableActionHidden('inscrire', $this->equipe)
        ->assertTableActionHidden('refuser', $this->equipe);
});

test('les équipes d\'une autre organisation sont introuvables', function () {
    $autre = Organisation::factory()->create();
    $leur = dansOrganisation($autre, fn () => Equipe::factory()->create());
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListEquipes::class)->assertCanNotSeeTableRecords([$leur]);

    $this->get("http://localhost/organisateur/{$this->organisation->slug}/equipes/{$leur->ulid}/modifier")->assertNotFound();
});
