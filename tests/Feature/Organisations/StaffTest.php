<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Pages\Staff;
use App\Models\Membre;
use App\Models\Organisation;
use App\Models\User;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->proprietaire = User::factory()->create();
    $this->admin = User::factory()->create();
    $this->controleur = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->admin, RoleOrganisation::Administrateur);
    $this->organisation->ajouterMembre($this->controleur, RoleOrganisation::Controleur);
});

function membreDe(Organisation $organisation, User $user): Membre
{
    return Membre::query()->where('organisation_id', $organisation->id)->where('user_id', $user->id)->sole();
}

test('l\'administrateur ajoute un membre par l\'e-mail de son compte', function () {
    $nouveau = User::factory()->create(['email' => 'awa@example.com']);
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(Staff::class)
        ->callAction('ajouter', data: ['email' => 'AWA@example.com', 'role' => RoleOrganisation::GestionnaireMatch->value])
        ->assertNotified('Membre ajouté au staff.');

    expect($this->organisation->roleDe($nouveau))->toBe(RoleOrganisation::GestionnaireMatch);

    Livewire::test(Staff::class)
        ->callAction('ajouter', data: ['email' => 'inconnu@example.com', 'role' => RoleOrganisation::Controleur->value])
        ->assertNotified('Aucun compte avec cet e-mail : la personne doit d’abord créer son compte, puis vous l’ajoutez.');
});

test('le rôle change et le membre se retire ; le propriétaire et soi-même ne se touchent pas', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(Staff::class)
        ->callTableAction('changerRole', membreDe($this->organisation, $this->controleur), data: ['role' => RoleOrganisation::Administrateur->value])
        ->assertNotified('Rôle changé.');
    expect($this->organisation->roleDe($this->controleur))->toBe(RoleOrganisation::Administrateur);

    Livewire::test(Staff::class)
        ->assertTableActionHidden('retirer', membreDe($this->organisation, $this->proprietaire))
        ->assertTableActionHidden('retirer', membreDe($this->organisation, $this->admin))
        ->callTableAction('retirer', membreDe($this->organisation, $this->controleur));
    expect($this->organisation->roleDe($this->controleur))->toBeNull();
});

test('un contrôleur voit le staff sans pouvoir le modifier', function () {
    entrerDansLEspace($this->controleur, $this->organisation);

    Livewire::test(Staff::class)
        ->assertSee($this->proprietaire->name)
        ->assertActionHidden('ajouter')
        ->assertTableActionHidden('retirer', membreDe($this->organisation, $this->admin));

    expect(fn () => App\Support\Organisations\Staff::retirer($this->organisation, $this->controleur, membreDe($this->organisation, $this->admin)))
        ->toThrow(HttpException::class);
});
