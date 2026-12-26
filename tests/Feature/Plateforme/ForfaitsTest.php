<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Distinctions\DistinctionResource;
use App\Filament\Plateforme\Resources\Forfaits\Pages\ManageForfaits;
use App\Filament\Plateforme\Resources\Organisations\Pages\ManageOrganisations;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Organisations\Staff;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->proprietaire = User::factory()->create();
    $this->gratuit = Forfait::query()->where('slug', 'gratuit')->sole();
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->organisation->forceFill(['forfait_id' => $this->gratuit->id])->save();
});

test('les drapeaux Pennant suivent le forfait ; sans forfait, tout est ouvert', function () {
    expect($this->organisation->aLaFonction(Fonction::Licences))->toBeTrue()
        ->and($this->organisation->aLaFonction(Fonction::MarqueBlanche))->toBeFalse();

    $this->gratuit->update(['fonctions' => array_values(array_diff($this->gratuit->fonctions, [Fonction::Palmares->value]))]);
    expect($this->organisation->fresh()->aLaFonction(Fonction::Palmares))->toBeFalse();

    $this->organisation->forceFill(['forfait_id' => null])->save();
    expect($this->organisation->fresh()->aLaFonction(Fonction::MarqueBlanche))->toBeTrue();
});

test('le forfait limite les tournois actifs et le staff', function () {
    $this->gratuit->update(['max_tournois_actifs' => 1, 'max_staff' => 2]);
    $this->organisation->unsetRelation('forfait');
    [$premier, $second] = dansOrganisation($this->organisation, fn () => Tournoi::factory()->count(2)->create()->all());
    dansOrganisation($this->organisation, fn () => $premier->changerStatut(StatutTournoi::Ouvert));

    expect(fn () => dansOrganisation($this->organisation, fn () => $second->fresh()->changerStatut(StatutTournoi::Ouvert)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Votre forfait Gratuit permet 1 tournoi actif à la fois');

    $this->organisation->ajouterMembre(User::factory()->create(), RoleOrganisation::Administrateur);
    $nouveau = User::factory()->create();
    expect(fn () => Staff::ajouter($this->organisation->fresh(), $this->proprietaire, $nouveau->email, RoleOrganisation::Controleur))
        ->toThrow(ValidationException::class, 'Votre forfait Gratuit permet 2 membres du staff');

    $this->organisation->forceFill(['forfait_id' => Forfait::query()->where('slug', 'pro')->value('id')])->save();
    dansOrganisation($this->organisation, fn () => $second->fresh()->changerStatut(StatutTournoi::Ouvert));
    Staff::ajouter($this->organisation->fresh(), $this->proprietaire, $nouveau->email, RoleOrganisation::Controleur);

    expect($this->organisation->roleDe($nouveau))->toBe(RoleOrganisation::Controleur);
});

test('la marque blanche retire la mention de la plateforme ; une fonction retirée se ferme dans l\'espace', function () {
    $page = 'http://toumodi.'.config('app.domaine').'/cookies';
    $this->get($page)->assertSee('Propulsé par');

    $this->organisation->forceFill(['forfait_id' => Forfait::query()->where('slug', 'pro-max')->value('id')])->save();
    $this->get($page)->assertDontSee('Propulsé par');

    $this->gratuit->update(['fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $this->gratuit->id])->save();
    entrerDansLEspace($this->proprietaire, $this->organisation);
    expect(DistinctionResource::canViewAny())->toBeFalse();
});

test('le super-administrateur règle les forfaits et en attribue un', function () {
    $this->actingAs(User::factory()->superAdmin()->create());
    Filament::setCurrentPanel(Filament::getPanel('plateforme'));

    Livewire::test(ManageForfaits::class)
        ->callTableAction('edit', $this->gratuit, data: ['max_staff' => 3, 'fonctions' => [...$this->gratuit->fonctions, Fonction::MarqueBlanche->value]])
        ->assertHasNoTableActionErrors();

    expect($this->gratuit->fresh()->max_staff)->toBe(3)
        ->and($this->organisation->fresh()->aLaFonction(Fonction::MarqueBlanche))->toBeTrue();

    $proMax = Forfait::query()->where('slug', 'pro-max')->sole();
    Livewire::test(ManageOrganisations::class)
        ->callTableAction('forfait', $this->organisation, data: ['forfait_id' => $proMax->id])
        ->assertNotified('Forfait changé.');

    expect($this->organisation->fresh()->forfait_id)->toBe($proMax->id);
});
