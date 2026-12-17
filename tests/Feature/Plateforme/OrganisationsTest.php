<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Plateforme\Resources\Organisations\OrganisationResource;
use App\Filament\Plateforme\Resources\Organisations\Pages\ManageOrganisations;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Moderation;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->superAdmin = User::factory()->superAdmin()->create();
    $this->proprietaire = User::factory()->create(['email' => 'awa@example.com']);
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)
        ->create(['statut' => StatutOrganisation::EnAttente, 'nom' => 'Ligue de Bouaké', 'slug' => 'bouake']);
});

function entrerDansLaPlateforme(User $user): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('plateforme'));
}

test('le super-administrateur valide une organisation en attente, qui devient publique', function () {
    entrerDansLaPlateforme($this->superAdmin);

    Livewire::test(ManageOrganisations::class)
        ->assertCanSeeTableRecords([$this->organisation])
        ->assertSee('awa@example.com')
        ->assertTableActionHidden('suspendre', $this->organisation)
        ->callTableAction('valider', $this->organisation)
        ->assertNotified('Organisation validée.');

    expect($this->organisation->fresh())
        ->statut->toBe(StatutOrganisation::Active)
        ->valide_at->not->toBeNull()
        ->and(OrganisationResource::getNavigationBadge())->toBeNull();

    $this->get('http://bouake.'.config('app.domaine').'/')->assertOk();
});

test('suspendre demande un motif, ferme la gestion, et la réactivation la rouvre', function () {
    $this->organisation->forceFill(['statut' => StatutOrganisation::Active])->save();
    entrerDansLaPlateforme($this->superAdmin);

    Livewire::test(ManageOrganisations::class)
        ->callTableAction('suspendre', $this->organisation, data: ['motif' => ''])
        ->assertHasTableActionErrors(['motif' => 'required']);

    Livewire::test(ManageOrganisations::class)
        ->callTableAction('suspendre', $this->organisation, data: ['motif' => 'Paiements contestés'])
        ->assertNotified('Organisation suspendue.');

    expect($this->organisation->fresh())->statut->toBe(StatutOrganisation::Suspendue)->motif_suspension->toBe('Paiements contestés')
        ->and($this->proprietaire->getTenants(Filament::getPanel('organisateur')))->toBeEmpty();

    Livewire::test(ManageOrganisations::class)->callTableAction('reactiver', $this->organisation);

    expect($this->organisation->fresh())->statut->toBe(StatutOrganisation::Active)->motif_suspension->toBeNull();
});

test('seul le super-administrateur ouvre la console et modère', function () {
    $this->actingAs($this->proprietaire)->get('/plateforme/organisations')->assertForbidden();

    expect(fn () => Moderation::valider($this->organisation, $this->proprietaire))
        ->toThrow(HttpException::class);
});
