<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Pages\Encaissement;
use App\Filament\Organisateur\Pages\Portefeuille as PagePortefeuille;
use App\Filament\Organisateur\Tenancy\CreerOrganisation;
use App\Filament\Plateforme\Pages\Reglages;
use App\Filament\Plateforme\Resources\Identites\Pages\ManageIdentites;
use App\Filament\Plateforme\Resources\Retraits\Pages\ManageRetraits;
use App\Models\CompteEncaissement;
use App\Models\Forfait;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Reglage;
use App\Models\RegleCommission;
use App\Models\Retrait;
use App\Models\Tournoi;
use App\Models\User;
use App\Models\VerificationIdentite;
use App\Support\Billetterie\Billetterie;
use App\Support\Facturation\Facturation;
use App\Support\OrganisationCourante;
use App\Support\Paiements\Acheteur;
use App\Support\Paiements\Paiements;
use App\Support\Paiements\PasserellePortefeuille;
use App\Support\Ventes\Identite;
use App\Support\Ventes\Portefeuille;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->travelTo('2027-01-10 10:00');
    $this->superAdmin = User::factory()->superAdmin()->avecDoubleAuthentification()->create();
    $this->proprietaire = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    RegleCommission::query()->create(['organisation_id' => $this->organisation->id, 'taux' => 10, 'debut' => '2027-01-01']);
    dansOrganisation($this->organisation, fn () => (new CompteEncaissement)->forceFill(['moyen' => 'portefeuille'])->save());
    $this->vendre = fn (int $prix): Paiement => dansOrganisation($this->organisation, function () use ($prix): Paiement {
        $offre = OffreBillet::query()->create(['tournoi_id' => Tournoi::factory()->create(['statut' => StatutTournoi::EnCours])->id, 'libelle' => 'Tribune', 'prix' => $prix]);
        $commande = Billetterie::commander($offre, Acheteur::sansCompte('Awa Koné', 'awa'.$offre->id.'@exemple.test'), 1, ['Awa Koné']);
        $paiement = $commande->paiements()->sole();
        Paiements::ouvrir($paiement, null);

        return Paiements::simuler($paiement, true);
    });
    $this->verifier = fn () => dansOrganisation($this->organisation, fn () => (new VerificationIdentite)->forceFill(['user_id' => $this->proprietaire->id, 'nom' => 'Le propriétaire', 'piece' => 'cni', 'statut' => 'acceptee'])->save());
    $this->retirer = fn (int $montant): Retrait => Portefeuille::demanderUnRetrait($this->organisation, $this->proprietaire, $montant, 'wave', '07 00 00 00 01', 'Le propriétaire');
    $this->console = function (): void {
        $this->actingAs($this->superAdmin);
        Filament::setCurrentPanel('plateforme');
        app(OrganisationCourante::class)->definir(null);
    };
});

test('la commission est retenue sur chaque vente et l\'argent se libère après le délai', function () {
    expect(($this->vendre)(20000)->passerelle)->toBe('portefeuille');
    expect(Portefeuille::solde($this->organisation))->toBe(['disponible' => 0, 'attente' => 18000, 'retraits' => 0, 'verse' => 0]);
    $this->travel(73)->hours();
    ($this->vendre)(1000);
    expect(Portefeuille::solde($this->organisation))->toMatchArray(['disponible' => 18000, 'attente' => 900]);

    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(PagePortefeuille::class)->assertSee('18 000 F CFA')->assertSee('Mode test')->assertActionHidden('retirer')->assertActionVisible('identite');
});

test('le propriétaire fait vérifier son identité, puis les photos disparaissent', function () {
    // Livewire efface les envois « vieux d'un jour » : pas de date déplacée ici.
    $this->travelBack();
    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(PagePortefeuille::class)
        ->callAction('identite', ['nom' => 'Koné Awa', 'piece' => 'cni', 'recto' => UploadedFile::fake()->image('recto.jpg', 800, 500), 'verso' => UploadedFile::fake()->image('verso.jpg', 800, 500)])
        ->assertHasNoFormErrors();
    $verification = VerificationIdentite::query()->sole();
    Storage::disk('local')->assertExists([$verification->recto, $verification->verso]);
    $photo = route('identite.photo', ['verification' => $verification->id, 'face' => 'recto']);
    $this->get($photo)->assertForbidden();

    ($this->console)();
    $this->get($photo)->assertOk();
    Livewire::test(ManageIdentites::class)->callTableAction('verifier', $verification)->assertHasNoTableActionErrors();
    Storage::disk('local')->assertMissing([$verification->recto, $verification->verso]);
    expect(DB::table('verifications_identite')->first())->statut->toBe('acceptee')->recto->toBeNull()->verso->toBeNull();
    $this->get($photo)->assertNotFound();
});

test('un retrait se demande, se verse ou se refuse', function () {
    ($this->vendre)(20000);
    $this->travel(73)->hours();
    expect(fn () => ($this->retirer)(5000))->toThrow(ValidationException::class, 'identité');
    ($this->verifier)();
    expect(fn () => ($this->retirer)(1000))->toThrow(ValidationException::class, 'commence à')
        ->and(fn () => ($this->retirer)(18001))->toThrow(ValidationException::class, 'au plus');

    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(PagePortefeuille::class)->callAction('retirer', ['montant' => 10000, 'operateur' => 'wave', 'numero' => '07 00 00 00 01', 'titulaire' => 'Koné Awa'])->assertHasNoFormErrors();
    expect(Portefeuille::solde($this->organisation))->toMatchArray(['disponible' => 8000, 'retraits' => 10000])
        ->and(fn () => ($this->retirer)(5000))->toThrow(ValidationException::class, 'déjà en cours');

    $premier = Retrait::query()->sole();
    ($this->console)();
    Livewire::test(ManageRetraits::class)->callTableAction('refuser', $premier, ['motif' => 'Numéro incorrect.'])->assertHasNoTableActionErrors();
    expect(Portefeuille::solde($this->organisation))->toMatchArray(['disponible' => 18000, 'retraits' => 0]);

    $second = ($this->retirer)(18000);
    Livewire::test(ManageRetraits::class)->callTableAction('verser', $second)->assertHasNoTableActionErrors();
    expect(Portefeuille::solde($this->organisation))->toMatchArray(['disponible' => 0, 'verse' => 18000])
        ->and(fn () => Portefeuille::traiter($second, $this->superAdmin, false, 'Trop tard'))->toThrow(ValidationException::class, 'déjà traité');
});

test('un remboursement revient du portefeuille, même après un retrait', function () {
    $paiement = ($this->vendre)(20000);
    $this->travel(73)->hours();
    ($this->verifier)();
    Portefeuille::traiter(($this->retirer)(18000), $this->superAdmin, true);
    dansOrganisation($this->organisation, fn () => Paiements::noterRemboursement($paiement, $this->proprietaire));
    expect(Portefeuille::solde($this->organisation)['disponible'])->toBe(-18000);
});

test('un changement de propriétaire refait la vérification ; les autres membres n\'y touchent pas', function () {
    ($this->verifier)();
    $administrateur = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation->ajouterMembre($administrateur, RoleOrganisation::Administrateur);
    $this->actingAs($administrateur)->get('http://'.config('app.domaine').'/organisateur/toumodi/portefeuille')->assertForbidden();

    $this->organisation->membres()->updateExistingPivot($this->proprietaire->id, ['role' => RoleOrganisation::Administrateur->value]);
    expect(Identite::estVerifiee($this->organisation->fresh()))->toBeFalse();
});

test('le portefeuille ne s\'ouvre jamais en production', function () {
    app()->detectEnvironment(fn (): string => 'production');
    expect(PasserellePortefeuille::estAutorisee())->toBeFalse()
        ->and(dansOrganisation($this->organisation, fn () => Paiements::estOuvert()))->toBeFalse()
        ->and(fn () => ($this->retirer)(5000))->toThrow(ValidationException::class, 'pas ouverts');
});

test('la commission déjà retenue n\'est pas facturée une seconde fois', function () {
    ($this->vendre)(20000);
    // Comme si l'argent était réel : seule la règle du portefeuille doit écarter la commission.
    DB::table('ecritures')->update(['est_test' => false]);
    $this->travelTo('2027-02-02');
    expect(Facturation::facturer($this->organisation->fresh(), CarbonImmutable::parse('2027-01-01')))->toBeNull();
    DB::table('paiements')->update(['passerelle' => 'saspay']);
    expect(Facturation::facturer($this->organisation->fresh(), CarbonImmutable::parse('2027-01-01'))->total)->toBe(2000);
});

test('le propriétaire choisit le portefeuille et les écrans s\'ouvrent', function () {
    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(Encaissement::class)->fillForm(['moyen' => 'portefeuille'])->call('enregistrer')->assertHasNoFormErrors()->assertNotified('Encaissement enregistré.');
    $racine = 'http://'.config('app.domaine');
    foreach (['portefeuille', 'affilies', 'codes-de-reduction', 'encaissement'] as $page) {
        $this->get($racine.'/organisateur/toumodi/'.$page)->assertOk();
    }
    $this->actingAs($this->superAdmin);
    foreach (['retraits', 'identites', 'reglages'] as $page) {
        $this->get($racine.'/plateforme/'.$page)->assertOk();
    }
});

test('une organisation créée s\'ouvre tout de suite, sauf réglage contraire ou au-delà du maximum', function () {
    ($this->console)();
    Livewire::test(Reglages::class)->fillForm(['inscription' => ['immediate' => true, 'maximum' => 1]])->call('enregistrer')->assertHasNoFormErrors();
    expect(Reglage::lire('inscription')['maximum'])->toBe(1);

    $createur = User::factory()->create();
    $creer = function (string $slug) use ($createur): Organisation {
        $this->actingAs($createur);
        Filament::setCurrentPanel('organisateur');
        Livewire::test(CreerOrganisation::class)->fillForm(['nom' => $slug, 'slug' => $slug, 'ville' => 'Toumodi', 'presentation' => 'Tournoi de quartier chaque été depuis 2015.'])->call('register')->assertHasNoFormErrors();

        return Organisation::query()->where('slug', $slug)->sole();
    };
    expect($creer('premiere'))->statut->toBe(StatutOrganisation::Active)->forfait_id->toBe(Forfait::parDefaut()->id)
        ->and($creer('seconde')->statut)->toBe(StatutOrganisation::EnAttente);
});
