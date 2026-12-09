<?php

use App\Enums\FormatTournoi;
use App\Enums\RoleOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Filament\Organisateur\Resources\Tournois\Pages\CreateTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\EditTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\ListTournois;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Se place dans l'espace organisateur, comme le font les middlewares de Filament.
 */
function entrerDansLEspace(User $user, Organisation $organisation): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel('organisateur');
    Filament::setTenant($organisation);
    app(OrganisationCourante::class)->definir($organisation);
}

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)->create();
});

test('la liste ne montre que les tournois de l\'organisation', function () {
    $autre = Organisation::factory()->create();
    $notre = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create());
    $leur = dansOrganisation($autre, fn () => Tournoi::factory()->create());

    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListTournois::class)
        ->assertCanSeeTableRecords([$notre])
        ->assertCanNotSeeTableRecords([$leur]);
});

test('un administrateur crée un tournoi, rangé dans son organisation en brouillon', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(CreateTournoi::class)
        ->fillForm([
            'nom' => 'Maracana de Noël',
            'format' => FormatTournoi::PoulesEtPhaseFinale,
            'max_equipes' => 16,
            'equipes_par_poule' => 4,
            'qualifies_par_poule' => 2,
            'systeme_croisement' => SystemeCroisement::Jumelees,
            'date_debut' => '2027-01-10',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $tournoi = Tournoi::sole();

    expect($tournoi->organisation_id)->toBe($this->organisation->id)
        ->and($tournoi->statut)->toBe(StatutTournoi::Brouillon)
        ->and($tournoi->slug)->toBe('maracana-de-noel');
});

test('la date de fin ne peut pas précéder la date de début', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(CreateTournoi::class)
        ->fillForm([
            'nom' => 'Tournoi',
            'max_equipes' => 8,
            'date_debut' => '2027-01-10',
            'date_fin' => '2027-01-05',
        ])
        ->call('create')
        ->assertHasFormErrors(['date_fin' => 'after_or_equal']);
});

test('ouvrir les inscriptions d\'un tournoi incomplet affiche ce qui manque', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['systeme_croisement' => null]));
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListTournois::class)
        ->callTableAction('ouvrir', $tournoi)
        ->assertNotified();

    expect($tournoi->fresh()->statut)->toBe(StatutTournoi::Brouillon);
});

test('ouvrir les inscriptions depuis la liste', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create());
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListTournois::class)->callTableAction('ouvrir', $tournoi);

    expect($tournoi->fresh()->statut)->toBe(StatutTournoi::Ouvert);
});

test('créer et régler les tournois est réservé au propriétaire et aux administrateurs', function (RoleOrganisation $role, bool $peutRegler) {
    $membre = User::factory()->create();
    $this->organisation->ajouterMembre($membre, $role);
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create());
    app(OrganisationCourante::class)->definir($this->organisation);

    expect($membre->can('viewAny', Tournoi::class))->toBeTrue()
        ->and($membre->can('view', $tournoi))->toBeTrue()
        ->and($membre->can('create', Tournoi::class))->toBe($peutRegler)
        ->and($membre->can('update', $tournoi))->toBe($peutRegler)
        ->and($membre->can('changerStatut', $tournoi))->toBe($peutRegler)
        ->and($membre->can('delete', $tournoi))->toBe($peutRegler);
})->with([
    'propriétaire' => [RoleOrganisation::Proprietaire, true],
    'administrateur' => [RoleOrganisation::Administrateur, true],
    'gestionnaire de match' => [RoleOrganisation::GestionnaireMatch, false],
    'contrôleur' => [RoleOrganisation::Controleur, false],
]);

test('un gestionnaire de match ne peut pas ouvrir la page de création', function () {
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);

    $this->actingAs($gestionnaire)
        ->get("/organisateur/{$this->organisation->slug}/tournois/creer")
        ->assertForbidden();
});

test('seul un brouillon peut être supprimé', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->statut(StatutTournoi::Ouvert)->create());
    app(OrganisationCourante::class)->definir($this->organisation);

    expect($this->admin->can('delete', $tournoi))->toBeFalse();
});

test('le tournoi d\'une autre organisation est introuvable dans le back-office', function () {
    $autre = Organisation::factory()->create();
    $leur = dansOrganisation($autre, fn () => Tournoi::factory()->create());

    $this->actingAs($this->admin)
        ->get("/organisateur/{$this->organisation->slug}/tournois/{$leur->ulid}/modifier")
        ->assertNotFound();
});

test('la page de modification utilise l\'identifiant ULID', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create());

    $this->actingAs($this->admin)
        ->get("/organisateur/{$this->organisation->slug}/tournois/{$tournoi->ulid}/modifier")
        ->assertOk()
        ->assertSee($tournoi->nom);

    $this->actingAs($this->admin)
        ->get("/organisateur/{$this->organisation->slug}/tournois/{$tournoi->id}/modifier")
        ->assertNotFound();
});

test('le format est verrouillé dans le formulaire après l\'ouverture', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->statut(StatutTournoi::Ouvert)->create());
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(EditTournoi::class, ['record' => $tournoi->ulid])
        ->assertFormFieldDisabled('max_equipes')
        ->assertFormFieldEnabled('lieu');
});
