<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Pages\Abonnement;
use App\Filament\Organisateur\Pages\Aide;
use App\Filament\Organisateur\Pages\Encaissement as PageEncaissement;
use App\Filament\Plateforme\Resources\Contrats\Pages\ManageContrats;
use App\Filament\Plateforme\Resources\DemandesSupport\Pages\ManageDemandesSupport;
use App\Filament\Plateforme\Resources\Factures\Pages\ManageFactures;
use App\Filament\Plateforme\Resources\ReglesCommission\Pages\ManageReglesCommission;
use App\Filament\Plateforme\Widgets\ChiffresPlateforme;
use App\Mail\MessagePlateforme;
use App\Models\Contrat;
use App\Models\DemandeSupport;
use App\Models\Facture;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\RegleCommission;
use App\Models\SignatureContrat;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Facturation\Facturation;
use App\Support\Facturation\SignatureDuContrat;
use App\Support\OrganisationCourante;
use App\Support\Organisations\Moderation;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    // Prix propres à ces tests : ceux de la console peuvent changer.
    Forfait::query()->where('slug', 'pro')->update(['prix' => 25000, 'periode' => 'tournoi']);
    Forfait::query()->where('slug', 'pro-max')->update(['prix' => 75000]);
    Mail::fake();
    config(['facturation.active' => true]);
    $this->travelTo('2027-02-01 08:00:00');
    $this->plateforme = User::factory()->avecDoubleAuthentification()->create(['est_super_admin' => true]);
    $this->proprietaire = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->abonner = function (string $forfait, string $depuis = '2027-01-10', ?string $offert = null): void {
        $this->organisation->forceFill(['forfait_id' => Forfait::query()->where('slug', $forfait)->value('id'), 'abonne_at' => $depuis, 'abonnement_offert_jusquau' => $offert])->save();
    };
    $this->vendre = function (string $le, int $brut, int $commission, bool $test = false): void {
        $paiement = DB::table('paiements')->insertGetId(['organisation_id' => $this->organisation->id, 'reference' => 'P-'.Str::random(8), 'payable_type' => 'x', 'payable_id' => 1,
            'objet' => 'billets', 'montant' => abs($brut), 'statut' => 'valide', 'created_at' => $le]);
        DB::table('ecritures')->insert(['organisation_id' => $this->organisation->id, 'paiement_id' => $paiement, 'type' => 'vente', 'libelle' => 'x', 'brut' => $brut, 'frais' => 0,
            'commission' => $commission, 'net' => $brut - $commission, 'est_test' => $test, 'created_at' => $le]);
    };
    $this->facturer = fn (string $mois): ?Facture => Facturation::facturer($this->organisation->fresh(), CarbonImmutable::parse($mois.'-01'));
    $this->factures = fn () => dansOrganisation($this->organisation, fn () => Facture::query()->with('lignes')->orderBy('id')->get());
});

function entrerDansLaPlateforme(User $user): void
{
    test()->actingAs($user);
    app(OrganisationCourante::class)->definir(null);
    Filament::setCurrentPanel('plateforme');
}

test('la facture du mois réunit l’abonnement et la commission des vraies ventes, une seule fois', function () {
    ($this->abonner)('pro-max');
    ($this->vendre)('2027-01-20 10:00:00', 10000, 300);
    ($this->vendre)('2027-01-21 10:00:00', 50000, 1500, test: true);
    ($this->vendre)('2027-02-01 00:30:00', 9000, 270);

    $facture = ($this->facturer)('2027-01');
    expect($facture->total)->toBe(75300)->and($facture->numero)->toBe('F-2027-00001')->and($facture->echeance->toDateString())->toBe('2027-02-08');
    expect(($this->facturer)('2027-01'))->toBeNull()->and(($this->factures)())->toHaveCount(1);
    Mail::assertSent(MessagePlateforme::class, 1);

    // Mois suivant : abonnement annuel déjà payé, seule la commission reste.
    $this->travelTo('2027-03-01 08:00:00');
    expect(($this->facturer)('2027-02')->total)->toBe(270);
});

test('un remboursement tardif se déduit de la commission suivante', function () {
    ($this->vendre)('2027-01-20 10:00:00', 10000, 300);
    ($this->facturer)('2027-01');
    ($this->vendre)('2027-02-05 10:00:00', -10000, -300);
    $this->travelTo('2027-03-01');
    expect(($this->facturer)('2027-02'))->toBeNull();
    ($this->vendre)('2027-03-05 10:00:00', 20000, 600);
    $this->travelTo('2027-04-01');
    expect(($this->facturer)('2027-03')->total)->toBe(300);
});

test('forfait par tournoi : chaque tournoi ouvert dans le mois est facturé, pas les brouillons ni la période offerte', function () {
    ($this->abonner)('pro', offert: '2027-01-15');
    dansOrganisation($this->organisation, function (): void {
        foreach (['2027-01-12' => 'Offert', '2027-01-20' => 'Coupe de janvier'] as $date => $nom) {
            Tournoi::factory()->create(['nom' => $nom, 'statut' => StatutTournoi::EnCours])->forceFill(['ouvert_at' => $date])->save();
        }
        Tournoi::factory()->create(['nom' => 'Brouillon']);
    });
    $facture = ($this->facturer)('2027-01');
    expect($facture->total)->toBe(25000)->and(($this->factures)()->first()->lignes->pluck('libelle')->all())->toBe(['Forfait Pro · Coupe de janvier']);
});

test('pilote sans forfait, période offerte ou facturation éteinte : aucun abonnement', function () {
    expect(($this->facturer)('2027-01'))->toBeNull();
    ($this->abonner)('pro-max', offert: '2027-06-30');
    expect(($this->facturer)('2027-01'))->toBeNull();
    // L'année commence à la fin de la période offerte.
    $this->travelTo('2027-08-01');
    expect(($this->facturer)('2027-07')->total)->toBe(75000);

    config(['facturation.active' => false]);
    DB::table('factures')->update(['echeance' => '2027-01-01']);
    $this->artisan('facturation:suivre')->expectsOutputToContain('Facturation éteinte')->assertSuccessful();
    expect($this->organisation->fresh()->statut)->toBe(StatutOrganisation::Active);
});

test('impayée : relance, 7 jours de grâce, suspension, puis réouverture au paiement', function () {
    ($this->abonner)('pro-max');
    $this->artisan('facturation:suivre')->expectsOutputToContain('1 facture(s), 0 relance(s), 0 suspension(s)');
    $facture = ($this->factures)()->sole();

    $this->travelTo('2027-02-09 07:00:00');
    $this->artisan('facturation:suivre')->expectsOutputToContain('1 relance(s), 0 suspension(s)');
    $this->travelTo('2027-02-15 07:00:00');
    $this->artisan('facturation:suivre')->expectsOutputToContain('0 relance(s), 0 suspension(s)');
    expect($this->organisation->fresh()->statut)->toBe(StatutOrganisation::Active);

    $this->travelTo('2027-02-16 07:00:00');
    $this->artisan('facturation:suivre')->expectsOutputToContain('1 suspension(s)');
    expect($this->organisation->fresh()->statut)->toBe(StatutOrganisation::Suspendue);
    $this->get('http://toumodi.'.config('app.domaine').'/')->assertOk();

    // Gestion fermée, mais la facture s'ouvre et se paie.
    $this->actingAs($this->proprietaire)->get(route('facture', $facture->ulid))->assertOk()->assertSee('75 000 F CFA');
    $this->post(route('facture.declarer', $facture->ulid), ['transaction' => 't_abc123'])->assertRedirect(route('facture', $facture->ulid));
    expect($facture->fresh()->transaction_declaree)->toBe('T_ABC123');

    entrerDansLaPlateforme($this->plateforme);
    Livewire::test(ManageFactures::class)->callAction(TestAction::make('confirmer')->table($facture), ['moyen' => 'Wave · T_ABC123'])->assertNotified('Facture payée.');
    expect($this->organisation->fresh()->statut)->toBe(StatutOrganisation::Active)->and(dansOrganisation($this->organisation, fn () => $facture->fresh()->statut))->toBe('payee');
});

test('un paiement déclaré suspend la relance ; introuvable, la facture redevient à payer', function () {
    ($this->abonner)('pro-max');
    $facture = ($this->facturer)('2027-01');
    Facturation::declarer($facture, $this->proprietaire, 'T_ABC123');
    $this->travelTo('2027-03-20');
    expect(Facturation::suivre())->toBe(['relances' => 0, 'suspensions' => 0]);
    Facturation::rejeterLaDeclaration($facture, $this->plateforme);
    // Jamais de suspension le jour même : la relance rouvre 7 jours.
    expect(Facturation::suivre())->toBe(['relances' => 1, 'suspensions' => 0]);
});

test('payer sa facture ne lève pas une suspension décidée par la plateforme', function () {
    ($this->abonner)('pro-max');
    $facture = ($this->facturer)('2027-01');
    Moderation::suspendre($this->organisation->fresh(), $this->plateforme, 'Fraude');
    Facturation::confirmer($facture, $this->plateforme, 'Wave');
    expect($this->organisation->fresh()->statut)->toBe(StatutOrganisation::Suspendue);
});

test('une facture ne se voit ni ne se déclare hors de son organisation', function () {
    ($this->abonner)('pro-max');
    $facture = ($this->facturer)('2027-01');
    $autre = User::factory()->avecDoubleAuthentification()->create();
    Organisation::factory()->avecMembre($autre, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active]);

    $this->get(route('facture', $facture->ulid))->assertRedirect();
    $this->actingAs($autre)->get(route('facture', $facture->ulid))->assertNotFound();
    $this->post(route('facture.declarer', $facture->ulid), ['transaction' => 'T_ABC123'])->assertNotFound();
    expect(fn () => Facturation::confirmer($facture, $this->proprietaire, 'Wave'))->toThrow(HttpException::class);
});

test('commission datée : la règle de l’organisation passe avant celle du forfait, à sa date', function () {
    ($this->abonner)('pro-max');
    $this->organisation->forfait->update(['commission' => 5]);
    $taux = fn (): float => RegleCommission::tauxPour($this->organisation->fresh());
    expect($taux())->toBe(5.0);

    RegleCommission::query()->create(['forfait_id' => $this->organisation->forfait_id, 'taux' => 4, 'debut' => '2027-02-01']);
    RegleCommission::query()->create(['organisation_id' => $this->organisation->id, 'taux' => 0, 'debut' => '2027-02-10', 'fin' => '2027-02-20']);
    expect($taux())->toBe(4.0);
    $this->travelTo('2027-02-20 23:00:00');
    expect($taux())->toBe(0.0);
    $this->travelTo('2027-02-21');
    expect($taux())->toBe(4.0);

    entrerDansLaPlateforme($this->plateforme);
    Livewire::test(ManageReglesCommission::class)->callAction('create', ['taux' => 3, 'debut' => '2027-03-01'])->assertHasActionErrors(['forfait_id']);
    Livewire::test(ManageReglesCommission::class)
        ->callAction('create', ['forfait_id' => $this->organisation->forfait_id, 'taux' => 3, 'debut' => '2027-03-01'])->assertHasNoActionErrors();
    $this->travelTo('2027-03-02');
    expect($taux())->toBe(3.0);
});

test('contrat : une fois publié il ne change plus, et il se signe avant d’encaisser', function () {
    entrerDansLaPlateforme($this->plateforme);
    Livewire::test(ManageContrats::class)->callAction('create', ['version' => '1.0', 'contenu' => "## Objet\n\n<script>alert(1)</script>\n\nTexte du contrat."])->assertHasNoActionErrors();
    $contrat = Contrat::query()->sole();
    expect($contrat->html()->toHtml())->not->toContain('<script')->toContain('<h2>Objet</h2>');
    expect(dansOrganisation($this->organisation, fn () => SignatureDuContrat::manque($this->organisation)))->toBeFalse();
    Livewire::test(ManageContrats::class)->callAction(TestAction::make('publier')->table($contrat));
    expect(fn () => $contrat->fresh()->update(['contenu' => 'Autre']))->toThrow(LogicException::class);

    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(PageEncaissement::class)->assertSee('Contrat à signer d’abord')->fillForm(['moyen' => 'wave', 'wave_lien' => 'https://pay.wave.com/m/M_x'])->call('enregistrer')->assertHasFormErrors(['moyen']);
    Livewire::test(Abonnement::class)->assertSee('Texte du contrat.')
        ->callAction(TestAction::make('signer')->schemaComponent('contrat', 'content'), ['nom' => 'Yao Konan', 'qualite' => 'Président', 'accord' => true])->assertHasNoActionErrors();
    $signature = SignatureContrat::query()->sole();
    expect($signature->empreinte)->toBe($contrat->empreinte())->and($signature->nom)->toBe('Yao Konan');
    expect(fn () => $signature->forceFill(['nom' => 'X'])->save())->toThrow(LogicException::class);
    Livewire::test(PageEncaissement::class)->fillForm(['moyen' => 'wave', 'wave_lien' => 'https://pay.wave.com/m/M_x'])->call('enregistrer')->assertHasNoFormErrors();
});

test('support : l’organisateur demande, la plateforme répond, l’autre organisation ne voit rien', function () {
    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(Aide::class)->callAction('demander', ['sujet' => 'Tirage', 'message' => 'Comment refaire le tirage ?', 'urgente' => true])->assertHasNoActionErrors();
    $demande = DemandeSupport::query()->sole();
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => str_starts_with($mail->sujet, 'URGENT'));

    entrerDansLaPlateforme($this->plateforme);
    Livewire::test(ManageDemandesSupport::class)->callAction(TestAction::make('repondre')->table($demande), ['reponse' => 'Dans Poules, puis Refaire.'])->assertHasNoActionErrors();
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo($this->proprietaire->email) && str_contains($mail->sujet, 'Réponse'));

    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(Aide::class)->assertSee('Dans Poules, puis Refaire.');
    $autre = User::factory()->create();
    entrerDansLEspace($autre, Organisation::factory()->avecMembre($autre, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active]));
    Livewire::test(Aide::class)->assertDontSee('Dans Poules');
});

test('le tableau de bord de la plateforme compte sans les paiements de test', function () {
    ($this->vendre)('2027-02-01 07:00:00', 10000, 300);
    ($this->vendre)('2027-02-01 07:00:00', 50000, 1500, test: true);
    entrerDansLaPlateforme($this->plateforme);
    Livewire::test(ChiffresPlateforme::class)->assertSee('10 000 F CFA')->assertSee('9 700 F CFA')->assertSee('300 F CFA')->assertDontSee('60 000 F CFA');
    $this->get('/plateforme')->assertOk();
});
