<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutPaiement;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Pages\PagePaiement;
use App\Filament\Organisateur\Pages\Encaissement as PageEncaissement;
use App\Filament\Organisateur\Resources\Paiements\Pages\ListPaiements;
use App\Filament\Organisateur\Resources\Ventes\Pages\ListVentes;
use App\Mail\BilletsEmis;
use App\Mail\MessagePlateforme;
use App\Models\Billet;
use App\Models\CommandeBillet;
use App\Models\CompteEncaissement;
use App\Models\Ecriture;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Billetterie\Billetterie;
use App\Support\Paiements\Encaissement;
use App\Support\Paiements\LienWave;
use App\Support\Paiements\Paiements;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    Http::preventStrayRequests();
    $this->proprietaire = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->client = User::factory()->create(['name' => 'Awa Koné', 'email' => 'awa@exemple.test']);
    $this->regler = fn (array $donnees, ?Organisation $organisation = null) => dansOrganisation($organisation ?? $this->organisation, fn () => (new CompteEncaissement)
        ->forceFill(['organisation_id' => ($organisation ?? $this->organisation)->id, ...$donnees])->save());
    $this->commander = fn (): Paiement => dansOrganisation($this->organisation, function (): Paiement {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]);
        $offre = OffreBillet::query()->create(['tournoi_id' => $tournoi->id, 'libelle' => 'Tribune', 'prix' => 2000]);

        return Billetterie::commander($offre->fresh(), $this->client, 1, ['Awa Koné'])->paiements()->firstOrFail();
    });
});

function fauxSasPay(string $session = 'PENDING', string $transaction = 'SUCCESS', string $hote = 'api.saspay.me'): void
{
    Http::fake([
        $hote.'/api/v1/checkout-sessions/' => Http::response(['data' => ['id' => 'sess-1', 'checkout_url' => 'https://pay.saspay.me/checkout/abc']], 201),
        $hote.'/api/v1/checkout-sessions/sess-1/status/' => Http::response(['data' => ['status' => $session, 'transaction_id' => 'tx-9', 'transaction_status' => $session === 'PAID' ? 'SUCCESS' : 'PENDING']]),
        $hote.'/api/v1/payments/tx-9/verify/' => Http::response(['data' => ['id' => 'tx-9', 'status' => $transaction, 'net_amount' => '1922.00', 'debited_amount' => '2000.00']]),
    ]);
}

function notifier(Organisation $organisation, string $secret, ?string $horodatage = null, string $evenement = 'transaction.success')
{
    $corps = json_encode(['event' => $evenement, 'data' => ['id' => 'tx-9']]);
    $horodatage ??= (string) now()->getTimestamp();

    return test()->call('POST', route('webhooks.saspay', $organisation), [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_TIMESTAMP' => $horodatage, 'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $horodatage.'.'.$corps, $secret),
    ], $corps);
}

test('SasPay : la page de paiement s’ouvre au prix exact, avec la clé de l’organisation', function () {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi']);
    fauxSasPay();
    $paiement = ($this->commander)();

    entrerDansLEspaceEquipe($this->client, $this->organisation);
    Livewire::withQueryParams(['reference' => $paiement->reference])->test(PagePaiement::class)
        ->assertSee('Vous payez exactement')->assertDontSee('sk_live_toumodi')
        ->callAction('payer')->assertRedirect('https://pay.saspay.me/checkout/abc');

    Http::assertSent(fn ($requete): bool => $requete->url() === 'https://api.saspay.me/api/v1/checkout-sessions/' && $requete->hasHeader('Authorization', 'Bearer sk_live_toumodi')
        && $requete['amount'] === '2000.00' && $requete['fee_charge_mode'] === 'DEDUCTED' && $requete['return_url'] === PagePaiement::urlDe($paiement));
    expect($paiement->fresh()->only(['passerelle', 'est_test', 'session_id']))->toBe(['passerelle' => 'saspay', 'est_test' => false, 'session_id' => 'sess-1']);
});

test('la page de paiement se met à jour toute seule une fois le paiement confirmé', function () {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi']);
    $paiement = ($this->commander)();
    entrerDansLEspaceEquipe($this->client, $this->organisation);
    $page = Livewire::withQueryParams(['reference' => $paiement->reference])->test(PagePaiement::class);
    $paiement->forceFill(['passerelle' => 'saspay', 'session_id' => 'sess-1'])->save();
    fauxSasPay('PAID');
    $page->call('actualiser')->assertSee('Paiement confirmé');
});

test('SasPay : le retour du client fait vérifier la transaction, délivre une seule fois et note les vrais frais', function () {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi']);
    fauxSasPay('PAID');
    $paiement = ($this->commander)();
    dansOrganisation($this->organisation, function () use ($paiement): void {
        $paiement->forceFill(['passerelle' => 'saspay', 'session_id' => 'sess-1'])->save();
        expect(Paiements::verifier($paiement)->statut)->toBe(StatutPaiement::Valide);
        Paiements::verifier($paiement);
        expect(Billet::query()->count())->toBe(1)->and(Ecriture::query()->sole()->only(['brut', 'frais', 'net']))->toBe(['brut' => 2000, 'frais' => 78, 'net' => 1922]);
    });
    Mail::assertSent(BilletsEmis::class, 1);
});

test('SasPay : une session payée dont la transaction n’est pas « SUCCESS » ne valide rien, une coupure non plus', function (Closure $reponse) {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi']);
    $paiement = ($this->commander)();
    dansOrganisation($this->organisation, function () use ($paiement, $reponse): void {
        $paiement->forceFill(['passerelle' => 'saspay', 'session_id' => 'sess-1'])->save();
        $reponse();
        expect(Paiements::verifier($paiement)->statut)->toBe(StatutPaiement::EnAttente)->and($paiement->session_id)->toBe('sess-1');
    });
})->with([
    'transaction en cours' => [fn () => fauxSasPay('PAID', 'PENDING')],
    'coupure réseau' => [fn () => Http::fake(fn () => throw new ConnectionException('coupure'))],
    'erreur du prestataire' => [fn () => Http::fake(['*' => Http::response([], 500)])],
]);

test('SasPay : un refus est expliqué au client et une page expirée peut être rouverte', function () {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi']);
    $paiement = ($this->commander)();
    dansOrganisation($this->organisation, function () use ($paiement): void {
        $paiement->forceFill(['passerelle' => 'saspay', 'session_id' => 'vieille', 'url_paiement' => 'https://pay.saspay.me/vieille'])->save();
        Http::fake(['*/checkout-sessions/vieille/status/' => Http::response(['data' => ['status' => 'EXPIRED']]),
            '*/checkout-sessions/' => Http::sequence()->push(['error' => ['amount' => ['Montant trop petit.']]], 400)->push(['error' => 'x'], 401)]);
        expect(fn () => Paiements::ouvrir($paiement, $this->client))->toThrow(ValidationException::class, 'SasPay refuse ce paiement : Montant trop petit.');
        expect($paiement->fresh()->session_id)->toBeNull();
        expect(fn () => Paiements::ouvrir($paiement, $this->client))->toThrow(ValidationException::class, 'la clé SasPay de l’organisation est refusée');
    });
});

test('notification signée : elle fait revérifier les paiements de cette organisation seulement', function () {
    $autre = Organisation::factory()->create(['statut' => StatutOrganisation::Active]);
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi', 'saspay_secret' => 'secret-toumodi']);
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_autre', 'saspay_secret' => 'secret-autre'], $autre);
    fauxSasPay('PAID');
    $paiement = ($this->commander)();
    dansOrganisation($this->organisation, fn () => $paiement->forceFill(['passerelle' => 'saspay', 'session_id' => 'sess-1'])->save());
    $statut = fn (): StatutPaiement => dansOrganisation($this->organisation, fn () => $paiement->fresh()->statut);

    notifier($this->organisation, 'secret-autre')->assertOk()->assertJson(['traite' => false]);
    notifier($this->organisation, 'secret-toumodi', (string) (time() - 600))->assertOk()->assertJson(['traite' => false]);
    notifier($autre, 'secret-autre')->assertOk()->assertJson(['traite' => true]);
    expect($statut())->toBe(StatutPaiement::EnAttente);

    notifier($this->organisation, 'secret-toumodi')->assertOk()->assertJson(['traite' => true]);
    expect($statut())->toBe(StatutPaiement::Valide);
    $this->get(route('webhooks.saspay.essai', $this->organisation))->assertOk()->assertJson(['ok' => true]);
});

test('le contrôle régulier confirme les paiements dont la notification s’est perdue', function () {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi']);
    fauxSasPay('PAID');
    $paiement = ($this->commander)();
    dansOrganisation($this->organisation, fn () => $paiement->forceFill(['passerelle' => 'saspay', 'session_id' => 'sess-1'])->save());

    $this->artisan('paiements:verifier')->expectsOutputToContain('1 paiement(s) confirmé(s)')->assertSuccessful();
    expect(dansOrganisation($this->organisation, fn () => $paiement->fresh()->statut))->toBe(StatutPaiement::Valide);
});

test('argent arrivé après l’annulation : rien n’est délivré, l’organisation est prévenue et note le remboursement', function () {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi']);
    $paiement = ($this->commander)();
    dansOrganisation($this->organisation, function () use ($paiement): void {
        $paiement->forceFill(['passerelle' => 'saspay', 'session_id' => 'sess-1'])->save();
        CommandeBillet::query()->update(['statut' => 'annulee']);
        $paiement->forceFill(['statut' => StatutPaiement::Annule])->save();
        fauxSasPay('PAID');
        expect(Paiements::verifierLesRecents())->toBe(1)->and($paiement->refresh()->est_tardif)->toBeTrue()->and(Billet::query()->count())->toBe(0);
    });
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => str_contains($mail->sujet, 'à rembourser'));

    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(ListPaiements::class)->assertCanSeeTableRecords([$paiement])->callAction(TestAction::make('rembourse')->table($paiement))->assertNotified('Remboursement noté.');
    expect($paiement->fresh()->statut)->toBe(StatutPaiement::Rembourse)->and((int) Ecriture::query()->sum('net'))->toBe(0);
});

test('une clé d’essai en production n’ouvre le paiement qu’aux administrateurs', function () {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_test_toumodi']);
    app()->detectEnvironment(fn () => 'production');
    $ouvert = fn (?User $user): bool => dansOrganisation($this->organisation, function () use ($user): bool {
        $user ? $this->actingAs($user) : auth()->logout();

        return Paiements::estOuvert();
    });
    expect($ouvert(null))->toBeFalse()->and($ouvert($this->client))->toBeFalse()->and($ouvert($this->proprietaire))->toBeTrue();
    app()->detectEnvironment(fn () => 'testing');
});

test('Wave : le client envoie son reçu, un administrateur le voit puis le valide', function () {
    ($this->regler)(['moyen' => 'wave', 'wave_lien' => 'https://pay.wave.com/m/M_toumodi/c/ci/']);
    $paiement = ($this->commander)();

    entrerDansLEspaceEquipe($this->client, $this->organisation);
    Livewire::withQueryParams(['reference' => $paiement->reference])->test(PagePaiement::class)
        ->assertActionHasUrl('payerWave', 'https://pay.wave.com/m/M_toumodi/c/ci/?amount=2000')->assertActionHidden('payer')
        ->callAction('envoyerRecu', ['capture' => UploadedFile::fake()->image('recu.png', 600, 1200), 'transaction' => 't_abc123xyz', 'montant' => 2000, 'telephone' => '07 00 00 00 00'])
        ->assertHasNoActionErrors()->assertRedirect(PagePaiement::urlDe($paiement));
    Livewire::withQueryParams(['reference' => $paiement->reference])->test(PagePaiement::class)->assertSee('vérification en cours')->assertActionHidden('annuler');
    $paiement->refresh();
    expect($paiement->statut)->toBe(StatutPaiement::EnVerification)->and($paiement->transaction_id)->toBe('T_ABC123XYZ')->and(Billet::query()->count())->toBe(0);
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => str_contains($mail->sujet, 'à vérifier'));

    $recu = route('paiements.recu', ['organisation' => 'toumodi', 'reference' => $paiement->reference]);
    $this->get($recu)->assertForbidden();

    // Réservation dépassée, mais reçu envoyé : les places restent gardées.
    $this->travel(30)->hours();
    expect(CommandeBillet::query()->reservantes()->count())->toBe(1);

    entrerDansLEspace($this->proprietaire, $this->organisation);
    $this->get($recu)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    Livewire::test(ListPaiements::class)->callAction(TestAction::make('verifier')->table($paiement))->assertNotified('Paiement validé.');
    expect($paiement->fresh()->statut)->toBe(StatutPaiement::Valide)->and($paiement->fresh()->verifie_par)->toBe($this->proprietaire->id)->and(Billet::query()->count())->toBe(1);
});

test('Wave : montant faux, numéro ou image déjà vus sont refusés ; un reçu refusé peut être renvoyé', function () {
    ($this->regler)(['moyen' => 'wave', 'wave_lien' => 'https://pay.wave.com/m/M_toumodi/c/ci/']);
    [$premier, $second] = [($this->commander)(), ($this->commander)()];
    $recu = UploadedFile::fake()->image('recu.png', 600, 1200);
    dansOrganisation($this->organisation, function () use ($premier, $second, $recu): void {
        expect(fn () => Paiements::envoyerRecu($premier, $this->client, 1500, 'T_ABC123', $recu))->toThrow(ValidationException::class, 'le montant à payer est de 2 000 F CFA');
        expect(fn () => Paiements::envoyerRecu($premier, $this->client, 2000, 'T_ABC123', UploadedFile::fake()->create('recu.png', 5)))->toThrow(ValidationException::class, 'image lisible');
        Paiements::envoyerRecu($premier, $this->client, 2000, 'T_ABC123', $recu);
        expect(fn () => Paiements::envoyerRecu($second, $this->client, 2000, 't_abc123', UploadedFile::fake()->image('autre.png', 700, 900)))->toThrow(ValidationException::class, 'déjà été utilisé');
        expect(fn () => Paiements::envoyerRecu($second, $this->client, 2000, 'T_AUTRE99', $recu))->toThrow(ValidationException::class, 'déjà été envoyée');
        expect(fn () => Paiements::validerRecu($premier, $this->client))->toThrow(HttpException::class);
        expect(fn () => Billetterie::annuler($premier->payable, $this->proprietaire, false))->toThrow(ValidationException::class, 'reçu Wave');

        Paiements::refuserRecu($premier, $this->proprietaire, 'Aucun paiement trouvé.');
        expect($premier->fresh()->statut)->toBe(StatutPaiement::Refuse)->and($premier->fresh()->transaction_id)->toBeNull();
        $this->travel(2)->minutes();
        Paiements::envoyerRecu($premier->fresh(), $this->client, 2000, 'T_ABC124', $recu);
        expect($premier->fresh()->statut)->toBe(StatutPaiement::EnVerification)->and(count(Storage::disk('local')->allFiles('recus-wave')))->toBe(1);
    });
});

test('seul un lien de Wave est accepté, et son montant est toujours le nôtre', function () {
    expect(LienWave::avecMontant('https://pay.wave.com/m/M_x/c/ci/?amount=5&a=1', 2000))->toBe('https://pay.wave.com/m/M_x/c/ci/?a=1&amount=2000')
        ->and(LienWave::estAccepte('https://pay.wave.com/m/M_x'))->toBeTrue()
        ->and(LienWave::estAccepte('http://pay.wave.com/m/M_x'))->toBeFalse()
        ->and(LienWave::estAccepte('https://pay.wave.com.pirate.test/m'))->toBeFalse()
        ->and(LienWave::estAccepte('https://pay.wave.com@pirate.test/m'))->toBeFalse()
        ->and(LienWave::estAccepte('https://piratewave.com/m'))->toBeFalse();
});

test('le propriétaire règle son compte : clés chiffrées, jamais réaffichées, connexion testée', function () {
    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(PageEncaissement::class)->assertSee('Paiement en ligne fermé')
        ->fillForm(['moyen' => 'saspay'])->call('enregistrer')->assertHasFormErrors(['moyen'])
        ->fillForm(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_1234567890', 'saspay_secret' => 'whsec_abcdefgh'])->call('enregistrer')->assertHasNoFormErrors();
    Livewire::test(PageEncaissement::class)->assertSee('Paiement en ligne ouvert')->assertSee('7890')->assertDontSee('sk_live_1234567890')->assertDontSee('whsec_abcdefgh')
        ->assertSee(route('webhooks.saspay', $this->organisation));

    $ligne = DB::table('comptes_encaissement')->first();
    expect($ligne->saspay_cle)->not->toContain('sk_live')->and(CompteEncaissement::query()->sole()->saspay_cle)->toBe('sk_live_1234567890')
        ->and(CompteEncaissement::query()->sole()->toArray())->not->toHaveKeys(['saspay_cle', 'saspay_secret']);

    // Champs laissés vides : les clés restent.
    Livewire::test(PageEncaissement::class)->fillForm(['moyen' => 'saspay'])->call('enregistrer')->assertHasNoFormErrors();
    expect(CompteEncaissement::query()->sole()->saspay_cle)->toBe('sk_live_1234567890');

    fauxSasPay();
    Encaissement::essayer($this->organisation, $this->proprietaire);
    Http::assertSent(fn ($requete): bool => $requete['amount'] === '200.00');
    expect(CompteEncaissement::query()->sole()->teste_at)->not->toBeNull();
});

test('un administrateur qui n’est pas propriétaire ne touche pas au compte d’encaissement', function () {
    $admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation->ajouterMembre($admin, RoleOrganisation::Administrateur);
    entrerDansLEspace($admin, $this->organisation);
    $this->get(PageEncaissement::getUrl())->assertForbidden();
    expect(fn () => Encaissement::enregistrer($this->organisation, $admin, ['moyen' => 'saspay', 'saspay_cle' => 'sk_live_pirate123']))->toThrow(HttpException::class);
});

test('le registre des ventes s’exporte en Excel', function () {
    ($this->regler)(['moyen' => 'saspay', 'saspay_cle' => 'sk_live_toumodi']);
    fauxSasPay('PAID');
    $paiement = ($this->commander)();
    entrerDansLEspace($this->proprietaire, $this->organisation);
    $paiement->forceFill(['passerelle' => 'saspay', 'session_id' => 'sess-1'])->save();
    Paiements::verifier($paiement);
    Livewire::test(ListVentes::class)->callAction('exporter')->assertFileDownloaded('ventes-'.now()->format('Y-m-d').'.xlsx');
});
