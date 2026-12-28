<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutDemandePresidence;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Pages\MonEspace;
use App\Filament\Equipe\Resources\Equipes\Pages\CreateEquipe;
use App\Filament\Equipe\Resources\Equipes\Pages\ListEquipes;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Mail\MessagePlateforme;
use App\Models\DemandePresidence;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->president, RoleOrganisation::PresidentEquipe)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create([
        'nom' => 'Coupe des quartiers',
        'statut' => StatutTournoi::Ouvert,
        'max_equipes' => 4,
        'equipes_par_poule' => 4,
        'qualifies_par_poule' => 2,
        'montant_inscription' => 5000,
    ]));
});

/**
 * Inscrit une équipe ; un compte qui n'a pas encore de rôle devient d'abord président dans l'organisation.
 */
function inscrire(Tournoi $tournoi, User $president, string $nom = 'Lions de Kokumbo'): Equipe
{
    if ($tournoi->organisation->roleDe($president) === null) {
        $tournoi->organisation->ajouterMembre($president, RoleOrganisation::PresidentEquipe);
    }

    return dansOrganisation($tournoi->organisation, fn () => $tournoi->inscrireUneEquipe($president, ['nom' => $nom, 'telephone' => '07 01 02 03 04']));
}

test('l\'accueil de l\'espace montre au président les tournois ouverts', function () {
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(MonEspace::class)
        ->assertSee('Coupe des quartiers')
        ->assertSee('Frais d’inscription : 5 000 F')
        ->assertSee('Places restantes : 4');
});

test('un président inscrit une équipe, en attente de validation', function () {
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::withQueryParams(['tournoi' => $this->tournoi->ulid])
        ->test(CreateEquipe::class)
        ->assertSchemaStateSet(['tournoi_id' => $this->tournoi->id])
        ->fillForm(['nom' => 'Lions de Kokumbo', 'ville' => 'Kokumbo', 'telephone' => '07 01 02 03 04', 'reglement' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $equipe = dansOrganisation($this->organisation, fn () => Equipe::sole());

    expect($equipe->statut)->toBe(StatutEquipe::EnAttente)
        ->and($equipe->president_id)->toBe($this->president->id)
        ->and($equipe->organisation_id)->toBe($this->organisation->id)
        ->and($this->tournoi->placesRestantes())->toBe(3);
});

test('le règlement doit être accepté et le nom libre dans le tournoi', function () {
    inscrire($this->tournoi, User::factory()->create(), 'Lions de Kokumbo');
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(CreateEquipe::class)
        ->fillForm(['tournoi_id' => $this->tournoi->id, 'nom' => 'lions de kokumbo', 'telephone' => '07 01 02 03 04', 'reglement' => false])
        ->call('create')
        ->assertHasFormErrors(['nom', 'reglement' => 'accepted']);
});

test('un nouveau compte inscrit son équipe directement : une seule validation, et un e-mail à chaque étape', function () {
    Mail::fake();
    $visiteur = User::factory()->create();
    $this->organisation->update(['email' => 'organisation@exemple.test']);
    entrerDansLEspaceEquipe($visiteur, $this->organisation);

    Livewire::withQueryParams(['tournoi' => $this->tournoi->ulid])->test(CreateEquipe::class)
        ->fillForm(['nom' => 'Racing Zone', 'telephone' => '07 01 02 03 04', 'reglement' => true])
        ->call('create')->assertHasNoFormErrors();

    $equipe = dansOrganisation($this->organisation, fn () => Equipe::sole());
    expect($equipe->statut)->toBe(StatutEquipe::EnAttente)
        ->and($this->organisation->roleDe($visiteur))->toBe(RoleOrganisation::PresidentEquipe);
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo('organisation@exemple.test') && $mail->sujet === 'Nouvelle équipe : Racing Zone');

    dansOrganisation($this->organisation, fn () => $equipe->changerStatut(StatutEquipe::Inscrite));
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo($visiteur->email) && $mail->sujet === 'Équipe inscrite : Racing Zone');
    Mail::assertSentCount(2);
});

test('le motif d\'un refus est envoyé au président', function () {
    Mail::fake();
    $equipe = inscrire($this->tournoi, $this->president);
    dansOrganisation($this->organisation, fn () => $equipe->changerStatut(StatutEquipe::Refusee, 'Dossier incomplet'));

    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo($this->president->email) && in_array('Motif : Dossier incomplet', $mail->lignes, true));
});

test('un compte refusé par l\'organisation n\'inscrit pas d\'équipe, même en refaisant une demande', function () {
    $refuse = User::factory()->create();
    dansOrganisation($this->organisation, fn () => DemandePresidence::factory()->create(['user_id' => $refuse->id, 'statut' => StatutDemandePresidence::Refusee]));
    $inscription = "http://localhost/espace/{$this->organisation->slug}/equipes/inscrire";

    $this->actingAs($refuse)->get($inscription)->assertForbidden();
    dansOrganisation($this->organisation, fn () => DemandePresidence::deposer($refuse, ['telephone' => '07 01 02 03 04']));
    $this->get($inscription)->assertForbidden();
    expect(fn () => dansOrganisation($this->organisation, fn () => $this->tournoi->inscrireUneEquipe($refuse, ['nom' => 'Racing', 'telephone' => '07 01 02 03 04'])))
        ->toThrow(RegleTournoiEnfreinte::class, 'L’organisation a refusé votre demande');
});

test('le bouton de la page publique ouvre le formulaire du bon tournoi', function () {
    $this->actingAs(User::factory()->create())
        ->get("http://localhost/espace/{$this->organisation->slug}?tournoi={$this->tournoi->ulid}")
        ->assertRedirect("http://localhost/espace/{$this->organisation->slug}/equipes/inscrire?tournoi={$this->tournoi->ulid}");
});

test('pendant le tournoi, l\'accueil du président montre son équipe et son prochain match', function () {
    $equipe = inscrire($this->tournoi, $this->president);
    dansOrganisation($this->organisation, function () use ($equipe): void {
        $equipe->changerStatut(StatutEquipe::Inscrite);
        $adverse = Equipe::factory()->create(['tournoi_id' => $this->tournoi->id, 'nom' => 'Aigles de Koko', 'statut' => StatutEquipe::Inscrite]);
        Rencontre::factory()->create(['tournoi_id' => $this->tournoi->id, 'equipe_domicile_id' => $equipe->id, 'equipe_exterieur_id' => $adverse->id, 'date_heure' => now()->addDay()]);
        $this->tournoi->forceFill(['statut' => StatutTournoi::EnCours])->saveQuietly();
    });
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(MonEspace::class)->assertSee('Prochain match')->assertSee('Aigles de Koko')->assertDontSee('Aucun tournoi');
});

test('une inscription respecte les règles du tournoi', function (Closure $preparer, string $message) {
    $preparer($this);

    expect(fn () => inscrire($this->tournoi->fresh(), $this->president))
        ->toThrow(RegleTournoiEnfreinte::class, $message);
})->with([
    'inscriptions pas ouvertes' => [fn ($test) => $test->tournoi->forceFill(['statut' => StatutTournoi::EnCours])->saveQuietly(), 'Les inscriptions ne sont pas ouvertes pour ce tournoi.'],
    'déjà une équipe' => [fn ($test) => inscrire($test->tournoi, $test->president, 'Première équipe'), 'Vous avez déjà inscrit une équipe à ce tournoi.'],
    'membre du staff' => [fn ($test) => $test->organisation->ajouterMembre($test->president, RoleOrganisation::Controleur), 'Vous faites partie de l’équipe d’organisation'],
]);

test('le président ne voit que ses équipes', function () {
    $mienne = inscrire($this->tournoi, $this->president);
    $autre = inscrire($this->tournoi, User::factory()->create(), 'Étoiles du Sud');

    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(ListEquipes::class)
        ->assertCanSeeTableRecords([$mienne])
        ->assertCanNotSeeTableRecords([$autre]);

    $this->get("http://localhost/espace/{$this->organisation->slug}/equipes/{$autre->ulid}")->assertNotFound();
});

test('le président retire son inscription tant qu\'elle n\'est pas validée', function () {
    $equipe = inscrire($this->tournoi, $this->president);
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(ViewEquipe::class, ['record' => $equipe->ulid])
        ->callAction('retirer');

    expect(Equipe::count())->toBe(0);
});

test('une équipe inscrite ne se retire plus par son président', function () {
    $equipe = inscrire($this->tournoi, $this->president);
    dansOrganisation($this->organisation, fn () => $equipe->changerStatut(StatutEquipe::Inscrite));
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(ViewEquipe::class, ['record' => $equipe->ulid])
        ->assertActionHidden('retirer');

    expect($equipe->motifNonAnnulable())->toBe('L’équipe est déjà inscrite : contactez l’organisation pour la retirer.');
});

test('la page publique du tournoi montre les équipes inscrites et le lien d\'inscription', function () {
    $inscrite = inscrire($this->tournoi, $this->president);
    dansOrganisation($this->organisation, fn () => $inscrite->changerStatut(StatutEquipe::Inscrite));
    inscrire($this->tournoi, User::factory()->create(), 'Équipe à valider');

    $this->get("http://{$this->organisation->slug}.localhost/tournois/{$this->tournoi->slug}")
        ->assertOk()
        ->assertSee('Lions de Kokumbo')
        ->assertDontSee('Équipe à valider')
        ->assertSee('Inscrire une équipe')
        ->assertSee("http://localhost/espace/{$this->organisation->slug}?tournoi={$this->tournoi->ulid}", false)
        ->assertSee('Partager sur WhatsApp');
});
