<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Plateforme\Resources\Comptes\Pages\ManageComptes;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->superAdmin = User::factory()->superAdmin()->create();
    $this->proprietaire = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)
        ->create(['statut' => StatutOrganisation::Active, 'nom' => 'Ligue de Bouaké']);
    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('plateforme'));
});

test('un compte sans historique est supprimé définitivement', function () {
    $visiteur = User::factory()->create();

    Livewire::test(ManageComptes::class)
        ->assertCanSeeTableRecords([$visiteur])
        ->callTableAction('supprimerCompte', $visiteur)
        ->assertNotified('Compte supprimé.');

    expect(User::query()->find($visiteur->id))->toBeNull();
});

test('un président d\'équipe est anonymisé : son équipe reste, il ne se connecte plus', function () {
    $president = User::factory()->create(['name' => 'Awa Koné', 'email' => 'awa@example.com']);
    $this->organisation->ajouterMembre($president, RoleOrganisation::PresidentEquipe);
    $equipe = dansOrganisation($this->organisation, fn () => Equipe::factory()->inscrite()->create(['tournoi_id' => Tournoi::factory()->create()->id, 'president_id' => $president->id]));

    Livewire::test(ManageComptes::class)
        ->callTableAction('supprimerCompte', $president)
        ->assertNotified('Compte anonymisé.');

    $president->refresh();
    expect($president->name)->toBe('Compte supprimé n° '.$president->id)
        ->and($president->email)->toEndWith('@compte-supprime.invalid')
        ->and($president->supprime_at)->not->toBeNull()
        ->and($president->canAccessPanel(Filament::getPanel('equipe')))->toBeFalse()
        ->and($president->organisations()->count())->toBe(0)
        ->and(dansOrganisation($this->organisation, fn () => $equipe->fresh()->president_id))->toBe($president->id);

    Livewire::test(ManageComptes::class)->assertCanNotSeeTableRecords([$president]);
});

test('ni son propre compte, ni le seul administrateur d\'une organisation', function () {
    Livewire::test(ManageComptes::class)
        ->assertTableActionHidden('supprimerCompte', $this->superAdmin)
        ->callTableAction('supprimerCompte', $this->proprietaire)
        ->assertNotified('Ce compte est le seul administrateur de Ligue de Bouaké : nommez d’abord un autre administrateur.');

    expect($this->proprietaire->fresh())->not->toBeNull()->supprime_at->toBeNull();
});
