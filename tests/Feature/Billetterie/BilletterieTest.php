<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutPaiement;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Pages\Billetterie as PageBilletterie;
use App\Filament\Equipe\Pages\MesBillets;
use App\Filament\Equipe\Pages\PagePaiement;
use App\Filament\Organisateur\Pages\ControleDesEntrees;
use App\Filament\Organisateur\Resources\OffresBillets\OffreBilletResource;
use App\Filament\Organisateur\Resources\OffresBillets\Pages\CreateOffreBillet;
use App\Filament\Organisateur\Resources\OffresBillets\Pages\EditOffreBillet;
use App\Filament\Organisateur\Resources\OffresBillets\RelationManagers\CommandesRelationManager;
use App\Filament\Organisateur\Resources\Ventes\Pages\ListVentes;
use App\Mail\BilletsEmis;
use App\Models\Billet;
use App\Models\CommandeBillet;
use App\Models\Ecriture;
use App\Models\Forfait;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Billetterie\Billetterie;
use App\Support\Comptes\ExportCompte;
use App\Support\Comptes\SuppressionCompte;
use App\Support\Paiements\Paiements;
use App\Support\Paiements\PasserelleTest;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->client = User::factory()->create(['name' => 'Awa Koné']);
    $this->tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]));
    $this->offrir = fn (array $donnees = []): OffreBillet => dansOrganisation($this->organisation, fn () => OffreBillet::query()->create(['tournoi_id' => $this->tournoi->id, 'libelle' => 'Tribune', 'prix' => 2000, ...$donnees]));
    $this->commander = fn (OffreBillet $offre, array $noms, ?User $client = null): CommandeBillet => dansOrganisation($this->organisation, fn () => Billetterie::commander($offre->fresh(), $client ?? $this->client, count($noms), $noms));
    $this->payer = fn (CommandeBillet $commande): Paiement => dansOrganisation($this->organisation, function () use ($commande): Paiement {
        $paiement = $commande->paiements()->firstOrFail();
        Paiements::ouvrir($paiement, $commande->user);
        app(PasserelleTest::class)->simuler($paiement, true);

        return Paiements::verifier($paiement);
    });
});

/**
 * Prestataire de test qui prélève des frais, pour vérifier le partage des montants.
 */
function avecFrais(int $frais): void
{
    app()->instance(PasserelleTest::class, new class($frais) extends PasserelleTest
    {
        public function __construct(private int $frais) {}

        public function etat(Paiement $paiement): array
        {
            $etat = parent::etat($paiement);

            return $etat['statut'] === 'paye' ? ['frais' => $this->frais] + $etat : $etat;
        }
    });
}

test('les billets n’existent qu’une fois le paiement confirmé par le prestataire, un par personne', function () {
    $commande = ($this->commander)(($this->offrir)(), ['Awa Koné', '  Yao   Kouassi ']);
    expect($commande->statut)->toBe('en_attente')->and($commande->montant)->toBe(4000);

    dansOrganisation($this->organisation, function () use ($commande): void {
        $paiement = $commande->paiements()->firstOrFail();
        Paiements::ouvrir($paiement, $this->client);
        // Revenir sur la page ne valide rien.
        expect(Paiements::verifier($paiement)->statut)->toBe(StatutPaiement::EnAttente)->and(Billet::query()->count())->toBe(0);
    });

    $paiement = ($this->payer)($commande);
    dansOrganisation($this->organisation, function () use ($commande, $paiement): void {
        Paiements::verifier($paiement);   // une deuxième réponse ne crée rien de plus
        expect($paiement->statut)->toBe(StatutPaiement::Valide)->and($commande->fresh()->statut)->toBe('payee')
            ->and(Billet::query()->orderBy('id')->pluck('titulaire')->all())->toBe(['Awa Koné', 'Yao Kouassi'])
            ->and(Ecriture::query()->count())->toBe(1);
    });
    Mail::assertSent(BilletsEmis::class, 1);
});

test('un paiement échoué laisse la commande ouverte, et le client peut réessayer', function () {
    $commande = ($this->commander)(($this->offrir)(), ['Awa Koné']);
    dansOrganisation($this->organisation, function () use ($commande): void {
        $paiement = $commande->paiements()->firstOrFail();
        Paiements::ouvrir($paiement, $this->client);
        app(PasserelleTest::class)->simuler($paiement, false);
        expect(Paiements::verifier($paiement)->statut)->toBe(StatutPaiement::EnAttente)->and($paiement->session_id)->toBeNull();
    });
    expect(($this->payer)($commande)->statut)->toBe(StatutPaiement::Valide);
});

test('le registre partage chaque vente, fige la commission et corrige par une écriture inverse', function () {
    avecFrais(60);
    $forfait = Forfait::query()->create(['slug' => 'pro-test', 'nom' => 'Pro', 'commission' => 3, 'fonctions' => array_keys(Fonction::options())]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();
    $commande = ($this->commander)(($this->offrir)(), ['Awa Koné']);
    $paiement = ($this->payer)($commande);
    $forfait->update(['commission' => 10]);

    dansOrganisation($this->organisation, function () use ($commande): void {
        $vente = Ecriture::query()->sole();
        expect($vente->only(['brut', 'frais', 'commission', 'net', 'est_test']))->toBe(['brut' => 2000, 'frais' => 60, 'commission' => 60, 'net' => 1880, 'est_test' => true]);
        expect(fn () => $vente->forceFill(['net' => 5000])->save())->toThrow(LogicException::class);
        expect(fn () => $vente->delete())->toThrow(LogicException::class);

        Billetterie::annuler($commande->fresh(), $this->admin, rembourse: true);
        expect((int) Ecriture::query()->sum('net'))->toBe(0)->and(Ecriture::query()->count())->toBe(2)
            ->and($commande->fresh()->statut)->toBe('annulee')->and(Billet::query()->sole()->statut)->toBe('annule');
    });
    expect(dansOrganisation($this->organisation, fn () => $paiement->fresh()->statut))->toBe(StatutPaiement::Rembourse);
});

test('le paiement de test ne marche jamais en production ; les billets gratuits, si', function () {
    app()->detectEnvironment(fn () => 'production');
    expect(Paiements::estOuvert())->toBeFalse();
    expect(fn () => ($this->commander)(($this->offrir)(), ['Awa Koné']))->toThrow(ValidationException::class, 'Le paiement en ligne n’est pas encore ouvert.');
    expect(($this->commander)(($this->offrir)(['prix' => 0]), ['Awa Koné'])->statut)->toBe('payee');
    app()->detectEnvironment(fn () => 'testing');
});

test('le quota tient compte des réservations de 24 heures et des annulations', function () {
    $offre = ($this->offrir)(['quota' => 3]);
    $premiere = ($this->commander)($offre, ['Awa Koné', 'Yao Kouassi']);
    $autre = User::factory()->create();
    expect(fn () => ($this->commander)($offre, ['Ali Touré', 'Issa Bamba'], $autre))->toThrow(ValidationException::class, 'Il ne reste que 1 place.');

    $this->travel(25)->hours();
    ($this->commander)($offre, ['Ali Touré', 'Issa Bamba'], $autre);
    // Réservation dépassée et places reprises : on ne paie plus.
    expect(fn () => dansOrganisation($this->organisation, fn () => Paiements::ouvrir($premiere->paiements()->sole(), $this->client)))
        ->toThrow(ValidationException::class, 'Vos places n’étaient réservées que 24 heures');

    dansOrganisation($this->organisation, fn () => Paiements::annulerParClient($premiere->paiements()->sole(), $this->client));
    expect(dansOrganisation($this->organisation, fn () => $premiere->fresh()->statut))->toBe('annulee');
});

test('les règles d’achat : maximum, noms, vente fermée, trois commandes en attente, forfait', function () {
    $offre = ($this->offrir)(['max_par_commande' => 2]);
    expect(fn () => ($this->commander)($offre, ['Awa Koné', 'Yao Kouassi', 'Ali Touré']))->toThrow(ValidationException::class, 'de 1 à 2 billets');
    expect(fn () => ($this->commander)($offre, ['Al']))->toThrow(ValidationException::class, 'nom complet');
    foreach (range(1, 3) as $i) {
        ($this->commander)($offre, ['Awa Koné']);
    }
    expect(fn () => ($this->commander)($offre, ['Awa Koné']))->toThrow(ValidationException::class, 'commandes en attente');

    expect(fn () => ($this->commander)(($this->offrir)(['vente_fin_at' => now()->subMinute()]), ['Awa Koné']))->toThrow(ValidationException::class, 'terminée');

    $forfait = Forfait::query()->create(['slug' => 'gratuit-test', 'nom' => 'Gratuit', 'fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();
    expect(fn () => ($this->commander)(($this->offrir)(), ['Awa Koné']))->toThrow(ValidationException::class, 'pas ouverte');
    $this->get('http://toumodi.'.config('app.domaine').'/billets/'.$offre->ulid)->assertNotFound();
});

test('l’acheteur commande, paie et retrouve ses billets à l’écran', function () {
    $offre = ($this->offrir)();
    entrerDansLEspaceEquipe($this->client, $this->organisation);

    Livewire::test(PageBilletterie::class)->assertSee('Tribune')->assertSee('2 000 F CFA')
        ->callAction(TestAction::make('acheter')->arguments(['offre' => $offre->ulid]), data: ['quantite' => 1, 'titulaires' => ['Awa Koné']])
        ->assertHasNoFormErrors()->assertRedirect(PagePaiement::urlDe(Paiement::query()->sole()));

    $reference = Paiement::query()->sole()->reference;
    Livewire::withQueryParams(['reference' => $reference])->test(PagePaiement::class)->assertSee('1 billet « Tribune »')
        ->assertActionHidden('simulerReussi')->callAction('payer')->assertRedirect();
    Livewire::withQueryParams(['reference' => $reference])->test(PagePaiement::class)->assertSee('Aucun argent n’est débité')
        ->callAction('simulerReussi')->assertRedirect();

    $billet = Billet::query()->sole();
    Livewire::test(MesBillets::class)->assertSee('Awa Koné')->assertSee($billet->numero)->assertSee('Voir ou imprimer les QR codes')->assertDontSee($billet->code);
});

test('les billets s’impriment un par page, pour leur acheteur seulement', function () {
    $commande = ($this->commander)(($this->offrir)(['prix' => 0]), ['Awa Koné', 'Yao Kouassi', 'Fatou Traoré']);
    dansOrganisation($this->organisation, fn () => $commande->billets()->where('titulaire', 'Yao Kouassi')->update(['statut' => 'utilise']));
    $url = route('billets.imprimer', ['organisation' => 'toumodi', 'commande' => $commande->ulid]);

    $this->get($url)->assertRedirect();
    $this->actingAs($this->admin)->get($url)->assertNotFound();
    $reponse = $this->actingAs($this->client)->get($url)->assertOk()->assertSee('Awa Koné')->assertDontSee('Yao Kouassi')->assertSee('noindex', false);
    expect(substr_count($reponse->getContent(), '<article class="billet">'))->toBe(2);
});

test('à l’entrée, un billet ne passe qu’une fois et un billet annulé est refusé', function () {
    $agent = User::factory()->create();
    $this->organisation->ajouterMembre($agent, RoleOrganisation::Controleur);
    ($this->commander)(($this->offrir)(['prix' => 0]), ['Awa Koné']);
    $billet = dansOrganisation($this->organisation, fn () => Billet::query()->sole());
    $lien = dansOrganisation($this->organisation, fn () => $billet->lienControle());

    entrerDansLEspace($agent, $this->organisation);
    Livewire::test(ControleDesEntrees::class)->call('ouvrir', $lien)->assertSee('Awa Koné')->assertSet('resultat', null)
        ->call('valider')->assertSet('resultat', true)->assertSee('Entrée validée pour Awa Koné.')
        ->call('valider')->assertSet('resultat', false)->assertSee('Billet déjà utilisé')
        ->call('suivant')->set('numero', strtolower(substr($billet->numero, 2)))->call('chercher')->assertSee('Billet déjà utilisé')->assertDontSee('Valider l’entrée')
        ->call('ouvrir', 'https://exemple.test/autre')->assertSet('resultat', false)->assertSee('Billet inconnu');
    Livewire::withQueryParams(['billet' => $billet->code])->test(ControleDesEntrees::class)->assertSee('Billet déjà utilisé');

    expect(fn () => Billetterie::annuler(CommandeBillet::query()->sole(), $this->admin, false))->toThrow(ValidationException::class, 'a déjà servi');

    // Seule cette page peut ouvrir la caméra.
    $this->get(ControleDesEntrees::getUrl(panel: 'organisateur', tenant: $this->organisation))->assertOk()->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
    expect($this->get('http://toumodi.'.config('app.domaine').'/')->headers->get('Permissions-Policy'))->toContain('camera=()');
});

test('seuls contrôleurs et administrateurs contrôlent, et seulement les billets de leur organisation', function () {
    ($this->commander)(($this->offrir)(['prix' => 0]), ['Awa Koné']);
    $billet = dansOrganisation($this->organisation, fn () => Billet::query()->sole());
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);
    entrerDansLEspace($gestionnaire, $this->organisation);
    Livewire::test(ControleDesEntrees::class)->assertForbidden();

    $autreAdmin = User::factory()->create();
    $autre = Organisation::factory()->avecMembre($autreAdmin, RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::Active]);
    entrerDansLEspace($autreAdmin, $autre);
    Livewire::test(ControleDesEntrees::class)->set('numero', $billet->numero)->call('chercher')->assertSee('Billet inconnu')->assertDontSee('Awa Koné');
    expect(OffreBillet::query()->count() + Paiement::query()->count() + Ecriture::query()->count())->toBe(0);
});

test('l’organisateur crée une offre, suit les commandes, annule et lit le registre', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    $formulaire = ['tournoi_id' => $this->tournoi->id, 'libelle' => 'Pass tournoi', 'prix' => 100, 'max_par_commande' => 5];
    Livewire::test(CreateOffreBillet::class)->fillForm($formulaire)->call('create')->assertHasFormErrors(['prix'])
        ->fillForm(['prix' => 1500])->call('create')->assertHasNoFormErrors();

    $offre = OffreBillet::query()->sole();
    $commande = ($this->commander)($offre, ['Awa Koné']);
    ($this->payer)($commande);

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ListVentes::class)->assertCanSeeTableRecords(Ecriture::query()->get())->assertSee('paiement de test');
    Livewire::test(CommandesRelationManager::class, ['ownerRecord' => $offre, 'pageClass' => EditOffreBillet::class])
        ->callAction(TestAction::make('annuler')->table($commande), data: ['rembourse' => false])->assertNotified('Commande annulée.')
        ->callAction(TestAction::make('rembourse')->table($commande))->assertNotified();
    expect((int) Ecriture::query()->sum('brut'))->toBe(0)->and(OffreBilletResource::canDelete($offre))->toBeFalse();
});

test('la page publique d’un tournoi montre ses offres et mène à l’achat', function () {
    $offre = ($this->offrir)();
    $fermee = ($this->offrir)(['libelle' => 'Loge cachée', 'est_active' => false]);
    $base = 'http://toumodi.'.config('app.domaine');

    $this->get($base.'/tournois/'.$this->tournoi->slug)->assertOk()->assertSee('Billetterie')->assertSee('Tribune')->assertDontSee('Loge cachée');
    $this->get($base.'/billets/'.$offre->ulid)->assertOk()->assertSee('2 000 F CFA')->assertSee('actionArguments', false);
    $this->get($base.'/billets/'.$fermee->ulid)->assertNotFound();
});

test('un compte qui a acheté est anonymisé, et son export contient ses achats', function () {
    $commande = ($this->commander)(($this->offrir)(), ['Awa Koné']);
    ($this->payer)($commande);
    $super = User::factory()->create();
    $super->forceFill(['est_super_admin' => true])->save();

    $export = ExportCompte::donnees($this->client, $super);
    expect($export['commandes_de_billets'])->toHaveCount(1)->and($export['paiements'])->toHaveCount(1);
    expect(SuppressionCompte::supprimer($this->client, $super))->toBe('anonymise');
    dansOrganisation($this->organisation, fn () => expect(Billet::query()->sole()->titulaire)->toBe('Nom effacé')->and($commande->fresh()->titulaires)->toBe(['Nom effacé'])
        ->and(Ecriture::query()->count())->toBe(1));
});
