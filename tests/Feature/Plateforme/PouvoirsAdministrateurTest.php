<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Tournois\Pages\ListTournois;
use App\Filament\Organisateur\Tenancy\CreerOrganisation;
use App\Filament\Plateforme\Resources\Comptes\Pages\ManageComptes;
use App\Filament\Plateforme\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Plateforme\Resources\Organisations\Pages\VoirOrganisation;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\EquipesRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\FacturesRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\JournalRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\StaffRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\TournoisRelationManager;
use App\Filament\Plateforme\Resources\Organisations\RelationManagers\VentesRelationManager;
use App\Mail\MessagePlateforme;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Comptes\AccesCompte;
use App\Support\Organisations\Assistance;
use App\Support\Organisations\Moderation;
use App\Support\Organisations\Staff;
use App\Support\Tournois\PhaseFinale;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Mail::fake();
    $this->superAdmin = User::factory()->superAdmin()->avecDoubleAuthentification()->create();
    $this->proprietaire = User::factory()->create(['email' => 'awa@example.com']);
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)
        ->create(['statut' => StatutOrganisation::Active, 'nom' => 'Ligue de Bouaké', 'slug' => 'bouake']);
    $this->tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['nom' => 'Coupe du quartier']));
    $this->equipe = dansOrganisation($this->organisation, fn () => Equipe::factory()->create(['tournoi_id' => $this->tournoi->id, 'nom' => 'AS Air France']));
    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('plateforme'));
});

function journalDe(Organisation $organisation): string
{
    return dansOrganisation($organisation, fn () => JournalAction::query()->pluck('details')->implode("\n"));
}

test('la fiche montre les tournois, équipes, ventes, factures, staff et l\'historique de cette organisation seulement', function () {
    $autre = Organisation::factory()->create();
    $tournoiAutre = dansOrganisation($autre, fn () => Tournoi::factory()->create(['nom' => 'Tournoi voisin']));

    $this->get('/plateforme/organisations/'.$this->organisation->getRouteKey())->assertOk()->assertSee('Ligue de Bouaké')->assertSee('awa@example.com')->assertSee('Pilote, sans limite');

    $liste = fn (string $classe) => Livewire::test($classe, ['ownerRecord' => $this->organisation, 'pageClass' => VoirOrganisation::class])->assertOk();
    $liste(TournoisRelationManager::class)->assertSee('Coupe du quartier')->assertDontSee('Tournoi voisin');
    $liste(EquipesRelationManager::class)->assertSee('AS Air France')->assertSee('Coupe du quartier');
    $liste(StaffRelationManager::class)->assertSee('awa@example.com');
    $liste(VentesRelationManager::class)->assertSee('Aucune vente');
    $liste(FacturesRelationManager::class)->assertSee('Aucune facture');
    Moderation::changerDeForfait($this->organisation, $this->superAdmin, null);
    $liste(JournalRelationManager::class)->assertSee('Forfait : aucun (pilote)');

    $this->actingAs($this->proprietaire)->get('/plateforme/organisations/'.$this->organisation->getRouteKey())->assertForbidden();
    expect($tournoiAutre->exists)->toBeTrue();
});

test('un accès s\'ouvre en plus du forfait ou se ferme, pour cette organisation seulement', function () {
    $forfait = Forfait::query()->where('slug', 'gratuit')->firstOrFail();
    $autre = Organisation::factory()->create();
    collect([$this->organisation, $autre])->each(fn (Organisation $organisation) => $organisation->forceFill(['forfait_id' => $forfait->id])->save());
    expect($this->organisation->aLaFonction(Fonction::MarqueBlanche))->toBeFalse()->and($this->organisation->aLaFonction(Fonction::Billetterie))->toBeTrue();

    Livewire::test(ManageOrganisations::class)
        ->callTableAction('acces', $this->organisation, ['ouvertes' => ['marque-blanche'], 'fermees' => ['marque-blanche']])
        ->assertNotified('Une fonction ne peut pas être ouverte et fermée à la fois.');
    Livewire::test(ManageOrganisations::class)
        ->callTableAction('acces', $this->organisation, ['ouvertes' => ['marque-blanche'], 'fermees' => ['billetterie']])->assertNotified('Accès réglés.');

    $organisation = $this->organisation->fresh();
    expect($organisation->aLaFonction(Fonction::MarqueBlanche))->toBeTrue()->and($organisation->aLaFonction(Fonction::Billetterie))->toBeFalse()
        ->and($autre->fresh()->aLaFonction(Fonction::Billetterie))->toBeTrue()
        ->and($organisation->messageFonctionFermee(Fonction::Billetterie))->toContain('Contactez la plateforme')
        ->and(journalDe($organisation))->toContain('ouvert en plus (Marque blanche', 'fermé (Billetterie');

    // Un changement de forfait ne touche pas ce qui a été réglé à la main ; tout vider rend la main au forfait.
    Moderation::changerDeForfait($organisation, $this->superAdmin, Forfait::query()->where('slug', 'pro')->firstOrFail());
    expect($organisation->fresh()->aLaFonction(Fonction::Billetterie))->toBeFalse();
    Moderation::reglerLesAcces($organisation, $this->superAdmin, [], []);
    expect($organisation->fresh()->aLaFonction(Fonction::Billetterie))->toBeTrue()->and($organisation->fresh()->fonctions_forcees)->toBeNull();
});

test('une fonction de base fermée ne s\'utilise vraiment plus', function () {
    $this->tournoi->forceFill(['statut' => StatutTournoi::EnCours]);
    dansOrganisation($this->organisation, fn () => $this->tournoi->save());
    $this->get('http://bouake.'.config('app.domaine').'/')->assertOk();

    Moderation::reglerLesAcces($this->organisation, $this->superAdmin, [], ['phase-finale', 'creation-tournoi', 'page-publique']);

    $this->get('http://bouake.'.config('app.domaine').'/')->assertNotFound();
    $this->get('http://'.config('app.domaine').'/')->assertOk()->assertDontSee('Coupe du quartier');
    dansOrganisation($this->organisation->fresh(), function (): void {
        expect($this->proprietaire->can('create', Tournoi::class))->toBeFalse()
            ->and(fn () => (new ReflectionMethod(PhaseFinale::class, 'verifierEnCours'))->invoke(null, $this->tournoi->fresh()))->toThrow(RegleTournoiEnfreinte::class, 'est fermé pour votre organisation');
    });
});

test('la plateforme entre dans un espace comme administrateur, et tout laisse une trace', function () {
    expect($this->superAdmin->canAccessTenant($this->organisation))->toBeFalse();

    Livewire::test(ManageOrganisations::class)->callTableAction('entrer', $this->organisation, ['motif' => ''])->assertHasTableActionErrors(['motif']);
    Livewire::test(ManageOrganisations::class)->callTableAction('entrer', $this->organisation, ['motif' => 'Il ne trouve pas ses poules'])->assertRedirect();

    expect($this->organisation->roleDe($this->superAdmin))->toBe(RoleOrganisation::Administrateur)
        ->and(Organisation::factory()->create()->roleDe($this->superAdmin))->toBeNull();
    $this->get('/organisateur/bouake')->assertOk()->assertSee('Vous aidez Ligue de Bouaké')->assertSee('Quitter cet espace');

    entrerDansLEspace($this->superAdmin, $this->organisation);
    Livewire::test(ListTournois::class)->assertCanSeeTableRecords([$this->tournoi]);
    $this->tournoi->fresh()->fill(['nom' => 'Coupe corrigée', 'max_joueurs_equipe' => 22])->save();

    expect(journalDe($this->organisation))->toContain('Il ne trouve pas ses poules', 'Changé : tournoi n° '.$this->tournoi->id, 'max joueurs equipe', '→ 22')->not->toContain('Coupe corrigée');

    Filament::setCurrentPanel(Filament::getPanel('plateforme'));
    $this->post('/plateforme/assistance/quitter')->assertRedirect();
    expect($this->organisation->roleDe($this->superAdmin))->toBeNull()->and(journalDe($this->organisation))->toContain('quitte l’espace');
});

test('l\'assistance se ferme seule après une heure, et personne d\'autre ne l\'ouvre', function () {
    expect(fn () => Assistance::entrer($this->organisation, $this->proprietaire, 'Curiosité'))->toThrow(HttpException::class);

    Assistance::entrer($this->organisation, $this->superAdmin, 'Aide');
    expect(Assistance::estEnCours($this->organisation, $this->proprietaire))->toBeFalse()->and($this->organisation->roleDe($this->proprietaire))->toBe(RoleOrganisation::Proprietaire);

    $this->travel(61)->minutes();
    expect($this->organisation->roleDe($this->superAdmin))->toBeNull()->and($this->superAdmin->canAccessTenant($this->organisation))->toBeFalse();
});

test('la plateforme corrige la fiche, change le propriétaire et le staff', function () {
    $nouveau = User::factory()->create(['email' => 'issa@example.com']);
    $page = fn () => Livewire::test(VoirOrganisation::class, ['record' => $this->organisation->getRouteKey()]);

    $page()->callAction('corriger', ['nom' => 'Ligue du Gbêkê', 'slug' => 'admin', 'dans_annuaire' => true])->assertHasActionErrors(['slug']);
    $page()->callAction('corriger', ['nom' => 'Ligue du Gbêkê', 'slug' => 'gbeke', 'ville' => 'Bouaké', 'dans_annuaire' => true])->assertHasNoActionErrors();
    expect($this->organisation->fresh())->nom->toBe('Ligue du Gbêkê')->slug->toBe('gbeke');

    $page()->callAction('proprietaire', ['email' => 'inconnu@example.com'])->assertNotified();
    $page()->callAction('proprietaire', ['email' => 'issa@example.com'])->assertNotified('Propriétaire changé.');
    expect($this->organisation->roleDe($nouveau))->toBe(RoleOrganisation::Proprietaire)->and($this->organisation->roleDe($this->proprietaire))->toBe(RoleOrganisation::Administrateur)
        ->and($this->organisation->adhesions()->where('role', RoleOrganisation::Proprietaire)->count())->toBe(1);

    $membre = $this->organisation->adhesions()->where('user_id', $this->proprietaire->id)->sole();
    Livewire::test(StaffRelationManager::class, ['ownerRecord' => $this->organisation, 'pageClass' => VoirOrganisation::class])
        ->callTableAction('changerRole', $membre, ['role' => RoleOrganisation::Controleur->value])->assertNotified('Rôle changé.')
        ->callTableAction('retirer', $membre)->assertNotified('Membre retiré du staff.')
        ->callTableAction('ajouter', data: ['email' => 'awa@example.com', 'role' => RoleOrganisation::GestionnaireMatch->value])->assertNotified('Membre ajouté au staff.');
    expect($this->organisation->roleDe($this->proprietaire))->toBe(RoleOrganisation::GestionnaireMatch)
        ->and(fn () => Staff::changerDeProprietaire($this->organisation, $nouveau, 'awa@example.com'))->toThrow(HttpException::class);
});

test('un compte bloqué ne se connecte plus et n\'a plus de rôle, puis se débloque', function () {
    Livewire::test(ManageComptes::class)
        ->assertTableActionHidden('bloquer', $this->superAdmin)
        ->callTableAction('bloquer', $this->proprietaire, ['motif' => 'Fraude signalée'])->assertNotified('Compte bloqué.');

    $bloque = $this->proprietaire->fresh();
    expect($bloque->canAccessPanel(Filament::getPanel('organisateur')))->toBeFalse()->and($this->organisation->roleDe($bloque))->toBeNull();
    $this->actingAs($bloque)->get('/organisateur/bouake')->assertForbidden();

    $this->actingAs($this->superAdmin);
    Livewire::test(ManageComptes::class)->callTableAction('debloquer', $bloque)->assertNotified('Compte débloqué.');
    expect($this->organisation->roleDe($bloque->fresh()))->toBe(RoleOrganisation::Proprietaire);
});

test('un super administrateur en nomme un autre et le retire, jamais lui-même', function () {
    Livewire::test(ManageComptes::class)->callTableAction('superAdmin', $this->proprietaire)->assertNotified('Droits changés.');
    expect($this->proprietaire->fresh()->estSuperAdmin())->toBeTrue();
    Livewire::test(ManageComptes::class)->callTableAction('superAdmin', $this->proprietaire->fresh())->assertNotified('Droits changés.');

    $nonConfirme = User::factory()->unverified()->create();
    expect($this->proprietaire->fresh()->estSuperAdmin())->toBeFalse()
        ->and(fn () => AccesCompte::retirerSuperAdmin($this->superAdmin, $this->superAdmin))->toThrow(ValidationException::class)
        ->and(fn () => AccesCompte::nommerSuperAdmin($nonConfirme, $this->superAdmin))->toThrow(ValidationException::class)
        ->and(fn () => AccesCompte::nommerSuperAdmin($nonConfirme, $this->proprietaire->fresh()))->toThrow(HttpException::class);
});

test('le propriétaire reçoit un e-mail quand son organisation est suspendue, puis rouverte', function () {
    Moderation::suspendre($this->organisation, $this->superAdmin, 'Paiements contestés');
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo('awa@example.com') && $mail->bouton === null
        && str_contains($mail->render(), 'Paiements contestés') && ! str_contains($mail->render(), '/organisateur/bouake'));

    Moderation::reactiver($this->organisation, $this->superAdmin);
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo('awa@example.com') && $mail->sujet === 'Votre espace est rouvert' && str_contains($mail->render(), '/organisateur/bouake'));
});

test('une nouvelle organisation attend l\'accord de la plateforme', function () {
    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel(Filament::getPanel('organisateur'));

    Livewire::test(CreerOrganisation::class)
        ->fillForm(['nom' => 'Ligue de Daloa', 'slug' => 'daloa', 'ville' => 'Daloa', 'presentation' => 'Tournoi de quartier avec seize équipes.'])
        ->call('register')->assertHasNoFormErrors();

    expect(Organisation::query()->where('slug', 'daloa')->sole()->statut)->toBe(StatutOrganisation::EnAttente);
});
