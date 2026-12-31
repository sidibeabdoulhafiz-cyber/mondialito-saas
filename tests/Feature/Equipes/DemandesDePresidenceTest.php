<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutDemandePresidence;
use App\Enums\StatutOrganisation;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Pages\MonEspace;
use App\Filament\Organisateur\Resources\DemandesPresidence\Pages\ListDemandesPresidence;
use App\Mail\MessagePlateforme;
use App\Models\DemandePresidence;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->visiteur = User::factory()->create();
});

test('tout compte ouvre l\'espace équipe d\'une organisation active, pas d\'une organisation en attente', function () {
    $enAttente = Organisation::factory()->create(['statut' => StatutOrganisation::EnAttente]);

    $this->actingAs($this->visiteur)
        ->get("http://localhost/espace/{$this->organisation->slug}")
        ->assertOk()
        ->assertSee('Inscrivez votre équipe');

    $this->actingAs($this->visiteur)
        ->get("http://localhost/espace/{$enAttente->slug}")
        ->assertNotFound();
});

test('un compte refusé fait une nouvelle demande, et l\'écran montre aussitôt qu\'elle est envoyée', function () {
    Mail::fake();
    dansOrganisation($this->organisation, fn () => DemandePresidence::factory()->create(['user_id' => $this->visiteur->id, 'statut' => StatutDemandePresidence::Refusee]));
    entrerDansLEspaceEquipe($this->visiteur, $this->organisation);

    Livewire::test(MonEspace::class)
        ->fillForm(['telephone' => '07 01 02 03 04', 'equipe' => 'Lions de Kokumbo'])
        ->call('demander')
        ->assertHasNoFormErrors()
        ->assertNotified('Demande envoyée : l’organisation va l’examiner.')
        ->assertSee('Votre demande est en cours d’examen')
        ->assertDontSee('Envoyer ma demande');

    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => str_starts_with($mail->sujet, 'Demande de présidence'));
    $demande = DemandePresidence::query()->latest('id')->first();

    expect($demande->user_id)->toBe($this->visiteur->id)
        ->and($demande->organisation_id)->toBe($this->organisation->id)
        ->and($demande->statut)->toBe(StatutDemandePresidence::EnAttente);
});

test('le téléphone est obligatoire pour demander la présidence', function () {
    entrerDansLEspaceEquipe($this->visiteur, $this->organisation);

    Livewire::test(MonEspace::class)
        ->fillForm(['telephone' => 'abc'])
        ->call('demander')
        ->assertHasFormErrors(['telephone' => 'regex']);

    expect(DemandePresidence::count())->toBe(0);
});

test('une demande n\'est déposée qu\'une fois, et jamais par le staff', function (bool $estStaff, string $message) {
    entrerDansLEspaceEquipe($this->visiteur, $this->organisation);

    if ($estStaff) {
        $this->organisation->ajouterMembre($this->visiteur, RoleOrganisation::GestionnaireMatch);
    } else {
        DemandePresidence::deposer($this->visiteur, ['telephone' => '07 01 02 03 04']);
    }

    expect(fn () => DemandePresidence::deposer($this->visiteur, ['telephone' => '07 01 02 03 04']))
        ->toThrow(RegleTournoiEnfreinte::class, $message);
})->with([
    'demande déjà en cours' => [false, 'Votre demande est déjà en cours d’examen.'],
    'membre du staff' => [true, 'Vous faites déjà partie de l’équipe d’organisation'],
]);

test('l\'organisation accepte une demande : le compte devient président d\'équipe et reçoit la réponse', function () {
    Mail::fake();
    $demande = dansOrganisation($this->organisation, fn () => DemandePresidence::factory()->create(['user_id' => $this->visiteur->id]));

    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListDemandesPresidence::class)
        ->assertCanSeeTableRecords([$demande])
        ->callTableAction('accepter', $demande);

    expect($demande->fresh()->statut)->toBe(StatutDemandePresidence::Acceptee)
        ->and($demande->fresh()->traitee_par)->toBe($this->admin->id)
        ->and($this->organisation->roleDe($this->visiteur))->toBe(RoleOrganisation::PresidentEquipe);
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo($this->visiteur->email) && $mail->sujet === 'Demande acceptée : inscrivez votre équipe');
});

test('l\'organisation refuse une demande avec une réponse, montrée au demandeur', function () {
    $demande = dansOrganisation($this->organisation, fn () => DemandePresidence::factory()->create(['user_id' => $this->visiteur->id]));

    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListDemandesPresidence::class)
        ->callTableAction('refuser', $demande, ['reponse' => 'Équipe inconnue de l’organisation.']);

    expect($demande->fresh()->statut)->toBe(StatutDemandePresidence::Refusee)
        ->and($this->organisation->roleDe($this->visiteur))->toBeNull();

    entrerDansLEspaceEquipe($this->visiteur, $this->organisation);

    Livewire::test(MonEspace::class)->assertSee('Équipe inconnue de l’organisation.');
});

test('seuls propriétaire et administrateurs examinent les demandes', function () {
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);

    $this->actingAs($gestionnaire)
        ->get("http://localhost/organisateur/{$this->organisation->slug}/presidents")
        ->assertForbidden();
});
