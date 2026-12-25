<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\TypeAvantage;
use App\Enums\TypeConception;
use App\Filament\Organisateur\Pages\Abonnement;
use App\Filament\Plateforme\Pages\Reglages;
use App\Filament\Plateforme\Resources\CodesPromo\Pages\ManageCodesPromo;
use App\Models\Avantage;
use App\Models\CodePromo;
use App\Models\Conception;
use App\Models\DemandeSupport;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\Reglage;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Affiches\Conceptions;
use App\Support\Facturation\Avantages;
use App\Support\Facturation\Facturation;
use App\Support\Filigrane;
use App\Support\Organisations\Moderation;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    $this->travelTo('2027-03-10 10:00');
    $this->superAdmin = User::factory()->superAdmin()->create();
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active]);
    $this->gratuit = Forfait::query()->where('slug', 'gratuit')->sole();
    $this->pro = Forfait::query()->where('slug', 'pro')->sole();
});

function codePromo(array $valeurs = []): CodePromo
{
    return CodePromo::query()->create(['code' => 'LIGUE25', 'type' => 'pourcent', 'valeur' => 20, 'est_actif' => true, ...$valeurs]);
}

test('les trois forfaits partent des règles décidées', function () {
    expect($this->gratuit->prix)->toBe(0)->and($this->gratuit->mis_en_avant)->toBeTrue()->and($this->gratuit->mention_plateforme)->toBeTrue()->and($this->gratuit->max_tournois_actifs)->toBeNull()
        ->and($this->pro->prix)->toBe(75000)->and($this->pro->mention_plateforme)->toBeFalse()
        ->and($this->pro->conceptionsComprises(TypeConception::Match))->toBeNull()->and($this->pro->conceptionsComprises(TypeConception::Partenaires))->toBe(0)
        ->and(Forfait::query()->where('slug', 'pro-max')->sole())->prix->toBe(100000)->affiches_impression->toBeTrue();
});

test('la mention suit le forfait et son texte se règle dans la console', function () {
    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel('plateforme');
    Livewire::test(Reglages::class)->fillForm(['mention' => 'Conçu avec Mondialito'])->call('enregistrer')->assertHasNoFormErrors();

    $this->organisation->forceFill(['forfait_id' => $this->gratuit->id])->save();
    expect(Filigrane::pour($this->organisation->refresh()))->toBe('Conçu avec Mondialito')->and(Filigrane::message('Match demain', $this->organisation))->toContain('Conçu avec Mondialito');
    $this->organisation->forceFill(['forfait_id' => $this->pro->id])->save();
    expect(Filigrane::pour($this->organisation->refresh()))->toBeNull()->and(Filigrane::message('Match demain', $this->organisation))->toBe('Match demain');
});

test('un code créé dans la console réduit la prochaine facture, une seule fois', function () {
    $this->actingAs($this->superAdmin);
    Filament::setCurrentPanel('plateforme');
    Livewire::test(ManageCodesPromo::class)->callAction('create', ['code' => 'ligue25', 'apporteur' => 'Ligue', 'type' => 'pourcent', 'valeur' => 20, 'est_actif' => true])->assertHasNoFormErrors();
    Moderation::changerDeForfait($this->organisation, $this->superAdmin, $this->pro);

    entrerDansLEspace($this->admin, $this->organisation->refresh());
    Livewire::test(Abonnement::class)->callAction('code', ['code' => ' Ligue25 ']);
    expect(Avantage::query()->sole()->libelle)->toBe('Code LIGUE25');
    expect(fn () => Avantages::utiliserUnCode($this->organisation, $this->admin, 'LIGUE25'))->toThrow(ValidationException::class, 'déjà utilisé');

    $this->travelTo('2027-04-02');
    $facture = Facturation::facturer($this->organisation, CarbonImmutable::parse('2027-03-01'));
    expect($facture->total)->toBe(60000)->and(Avantage::query()->sole()->utilise_at)->not->toBeNull();

    $this->travelTo('2028-04-02');
    expect(Facturation::facturer($this->organisation, CarbonImmutable::parse('2028-03-01'))->total)->toBe(75000);
});

test('une réduction totale donne une facture à zéro déjà réglée', function () {
    codePromo(['valeur' => 100]);
    Moderation::changerDeForfait($this->organisation, $this->superAdmin, $this->pro);
    Avantages::utiliserUnCode($this->organisation->refresh(), $this->admin, 'LIGUE25');
    $this->travelTo('2027-04-02');
    $facture = Facturation::facturer($this->organisation, CarbonImmutable::parse('2027-03-01'));
    expect($facture->total)->toBe(0)->and($facture->refresh()->statut)->toBe('payee');
});

test('un code périmé, fermé ou épuisé est refusé', function (array $valeurs) {
    $code = codePromo($valeurs);

    if ($code->max_utilisations) {
        $autre = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active]);
        Avantages::utiliserUnCode($autre, $this->admin, 'LIGUE25');
    }

    expect(fn () => Avantages::utiliserUnCode($this->organisation, $this->admin, 'LIGUE25'))->toThrow(ValidationException::class);
})->with([[['fin' => '2027-03-09']], [['debut' => '2027-03-11']], [['est_actif' => false]], [['max_utilisations' => 1]]]);

test('des mois offerts attendent un forfait payant, puis repoussent la première facture', function () {
    codePromo(['type' => 'mois', 'valeur' => 2]);
    Moderation::changerDeForfait($this->organisation, $this->superAdmin, $this->gratuit);
    Avantages::utiliserUnCode($this->organisation->refresh(), $this->admin, 'LIGUE25');
    expect($this->organisation->refresh()->abonnement_offert_jusquau)->toBeNull();

    Moderation::changerDeForfait($this->organisation, $this->superAdmin, $this->pro);
    expect($this->organisation->refresh()->abonnement_offert_jusquau->toDateString())->toBe('2027-05-10');

    $this->travelTo('2027-07-01');
    expect(Facturation::facturer($this->organisation, CarbonImmutable::parse('2027-03-01')))->toBeNull()
        ->and(Facturation::facturer($this->organisation, CarbonImmutable::parse('2027-04-01')))->toBeNull()
        ->and(Facturation::facturer($this->organisation, CarbonImmutable::parse('2027-06-01')))->toBeNull();
});

test('des mois offerts après un an payé ne font pas payer deux fois', function () {
    Moderation::changerDeForfait($this->organisation, $this->superAdmin, $this->pro);
    $this->travelTo('2027-04-02');
    expect(Facturation::facturer($this->organisation->refresh(), CarbonImmutable::parse('2027-03-01'))->total)->toBe(75000);

    codePromo(['type' => 'mois', 'valeur' => 2]);
    Avantages::utiliserUnCode($this->organisation, $this->admin, 'LIGUE25');
    expect($this->organisation->refresh()->abonnement_offert_jusquau->toDateString())->toBe('2028-04-29');
    $this->travelTo('2028-07-01');
    expect(Facturation::facturer($this->organisation, CarbonImmutable::parse('2028-03-01')))->toBeNull();
});

test('le parrain et le filleul sont récompensés une fois, au premier tournoi ouvert', function () {
    $filleule = Organisation::factory()->avecMembre($this->superAdmin, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active]);
    $filleule->forceFill(['parrainee_par_id' => $this->organisation->id, 'forfait_id' => $this->gratuit->id])->save();
    $this->organisation->forceFill(['forfait_id' => $this->gratuit->id])->save();

    foreach ([1, 2] as $i) {
        dansOrganisation($filleule, fn () => Tournoi::factory()->create(['statut' => StatutTournoi::Brouillon, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2])->changerStatut(StatutTournoi::Ouvert));
    }

    expect(dansOrganisation($this->organisation, fn () => Avantage::query()->sole()))->type->toBe(TypeAvantage::Conceptions)->valeur->toBe(2)
        ->and(dansOrganisation($filleule, fn () => Avantage::query()->sole()->valeur))->toBe(1);

    // Le forfait gratuit n'a pas de conception : la récompense en ouvre, puis s'épuise.
    dansOrganisation($this->organisation, function (): void {
        $tournoi = Tournoi::factory()->create();
        $demander = fn () => Conceptions::demander($this->organisation->refresh(), $this->admin, $tournoi, TypeConception::Match, 'Affiche de la finale');
        $premiere = $demander();
        Conceptions::refuser($premiere, $this->superAdmin, 'Photo floue');
        $demander();
        $demander();
        expect(Conceptions::offertes())->toBe(0)->and(Conception::query()->count())->toBe(3)->and($demander)->toThrow(ValidationException::class);
    });
});

test('le parrainage se ferme et se limite dans la console', function () {
    Reglage::ecrire('parrainage', ['actif' => false, 'declencheur' => 'validation']);
    $filleules = Organisation::factory()->count(2)->create(['statut' => StatutOrganisation::EnAttente]);
    $filleules->each(fn (Organisation $filleule) => $filleule->forceFill(['parrainee_par_id' => $this->organisation->id])->save());
    Moderation::valider($filleules[0], $this->superAdmin);
    expect(dansOrganisation($this->organisation, fn () => Avantage::query()->count()))->toBe(0);

    Reglage::ecrire('parrainage', ['actif' => true, 'declencheur' => 'validation', 'plafond' => 1]);
    Avantages::recompenserLeParrainage($filleules[0]->refresh(), 'validation');
    Moderation::valider($filleules[1], $this->superAdmin);
    expect(dansOrganisation($this->organisation, fn () => Avantage::query()->count()))->toBe(1);
});

test('un organisateur demande un forfait payant sans rien payer', function () {
    $this->organisation->forceFill(['forfait_id' => $this->gratuit->id])->save();
    entrerDansLEspace($this->admin, $this->organisation->refresh());
    Livewire::test(Abonnement::class)->assertSee('Gratuit')->assertSee('100 000 F CFA')
        ->callAction(TestAction::make('demander'.$this->pro->id)->schemaComponent('forfaits.forfait-'.$this->pro->id, 'content'));
    expect(DemandeSupport::query()->sole()->sujet)->toBe('Demande du forfait Pro')->and($this->organisation->refresh()->forfait_id)->toBe($this->gratuit->id);
});
