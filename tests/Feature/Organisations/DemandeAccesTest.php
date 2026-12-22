<?php

use App\Enums\NiveauOrganisation;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Pages\AccesEtVisibilite;
use App\Filament\Organisateur\Resources\Tournois\Pages\ListTournois;
use App\Filament\Organisateur\Widgets\AssistantDeDemarrage;
use App\Filament\Plateforme\Resources\Organisations\Pages\ManageOrganisations;
use App\Mail\MessagePlateforme;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Organisations\DemandeAcces;
use App\Support\Organisations\Demarrage;
use App\Support\Tournois\ModelesTournoi;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Mail::fake();
    $this->superAdmin = User::factory()->superAdmin()->create();
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->enAttente()->avecMembre($this->admin)->create(['presentation' => 'Tournoi de quartier à Toumodi.']);
});

test('la plateforme refuse une demande avec un motif ; l\'organisateur corrige et la renvoie', function () {
    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel('plateforme');
    Livewire::test(ManageOrganisations::class)
        ->callTableAction('refuser', $this->organisation, ['motif' => 'Précisez le lieu et les dates.'])->assertHasNoTableActionErrors();
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo($this->admin->email));
    expect($this->organisation->fresh()->statut)->toBe(StatutOrganisation::EnAttente);

    entrerDansLEspace($this->admin, $this->organisation->fresh());
    Livewire::test(AccesEtVisibilite::class)->assertSee('Précisez le lieu et les dates.')
        ->callAction(TestAction::make('renvoyer')->schemaComponent('acces', schema: 'content'), ['presentation' => 'Tournoi à Toumodi, du 1er au 20 août, 16 équipes.'])->assertHasNoActionErrors();

    expect($this->organisation->fresh()->acces_refuse_at)->toBeNull();
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo($this->superAdmin->email));
});

test('le niveau vérifié se demande avec un profil complet et s\'accorde après contrôle', function () {
    $this->organisation->forceFill(['statut' => StatutOrganisation::Active])->save();
    expect(fn () => DemandeAcces::demanderLaVerification($this->organisation, $this->admin, 'Je suis le président.'))
        ->toThrow(ValidationException::class, 'le logo');

    $this->organisation->forceFill(['ville' => 'Toumodi', 'logo' => 'organisations/logos/a.png'])->save();
    DemandeAcces::demanderLaVerification($this->organisation, $this->admin, 'Je suis le président.');

    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel('plateforme');
    Livewire::test(ManageOrganisations::class)
        ->callTableAction('verification', $this->organisation, ['decision' => 'non'])->assertHasTableActionErrors(['reponse'])
        ->setTableActionData(['decision' => 'oui'])->callMountedTableAction()->assertHasNoTableActionErrors();

    expect($this->organisation->fresh()->niveau)->toBe(NiveauOrganisation::Verifie);
    $this->get('http://'.$this->organisation->slug.'.localhost/')->assertSee('Organisateur vérifié');
});

test('seule la plateforme décide, et seul un administrateur demande', function () {
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);

    expect(fn () => DemandeAcces::refuser($this->organisation, $this->admin, 'Non'))->toThrow(HttpException::class)
        ->and(fn () => DemandeAcces::deciderLaVerification($this->organisation, $this->admin, true))->toThrow(HttpException::class)
        ->and(fn () => DemandeAcces::demanderLaVerification($this->organisation, $gestionnaire, 'Bonjour'))->toThrow(HttpException::class);

    entrerDansLEspace($gestionnaire, $this->organisation);
    expect(AccesEtVisibilite::canAccess())->toBeFalse()->and(AssistantDeDemarrage::canView())->toBeFalse();
});

test('l\'assistant de démarrage suit ce qui est fait, et se masque', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    expect(AssistantDeDemarrage::canView())->toBeTrue()
        ->and(collect(Demarrage::etapes($this->organisation))->firstWhere('titre', 'Créer votre premier tournoi')['fait'])->toBeFalse();

    Tournoi::factory()->create();
    expect(collect(Demarrage::etapes($this->organisation))->firstWhere('titre', 'Créer votre premier tournoi')['fait'])->toBeTrue();

    Livewire::test(AssistantDeDemarrage::class)->assertSee('Ouvrir les inscriptions')->call('masquer');
    expect(AssistantDeDemarrage::canView())->toBeFalse();
});

test('l\'assistant de création donne un brouillon prêt à ouvrir', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ListTournois::class)->callAction('assistant', [
        'modele' => 'classique', 'nom' => 'Coupe de Noël', 'lieu' => 'Toumodi', 'date_debut' => now()->addMonth()->toDateString(), 'montant_inscription' => 5000,
    ])->assertHasNoActionErrors();

    $tournoi = Tournoi::query()->sole();
    expect($tournoi->statut)->toBe(StatutTournoi::Brouillon)->and($tournoi->max_equipes)->toBe(16)->and($tournoi->montant_inscription)->toBe(5000);
});

test('chaque modèle est complet : les inscriptions peuvent s\'ouvrir', function (string $modele) {
    dansOrganisation($this->organisation, function () use ($modele): void {
        $tournoi = ModelesTournoi::creer($modele, ['nom' => 'Essai', 'date_debut' => now()->addMonth()->toDateString()])->fresh();
        expect($tournoi->manquesPourOuvrir())->toBe([]);
        $tournoi->changerStatut(StatutTournoi::Ouvert);
        expect($tournoi->fresh()->statut)->toBe(StatutTournoi::Ouvert);
    });
})->with(['quartier', 'classique', 'grand', 'coupe', 'grande_coupe']);
