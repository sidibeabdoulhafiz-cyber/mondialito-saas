<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutPaiement;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Pages\PagePaiement;
use App\Filament\Equipe\Resources\Equipes\Pages\CreateEquipe;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Filament\Organisateur\Resources\Equipes\Pages\ListEquipes;
use App\Models\Ecriture;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Comptes\SuppressionCompte;
use App\Support\Paiements\Paiements;
use App\Support\Paiements\PasserelleTest;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->president, RoleOrganisation::PresidentEquipe);
    $this->dans = fn (callable $action): mixed => dansOrganisation($this->organisation, $action);
    $this->tournoi = ($this->dans)(fn () => Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2, 'montant_inscription' => 5000]));
    $this->inscrire = fn (): Equipe => ($this->dans)(fn () => $this->tournoi->fresh()->inscrireUneEquipe($this->president, ['nom' => 'Lions', 'telephone' => '07 01 02 03 04']));
    $this->demander = fn (Equipe $equipe): Paiement => ($this->dans)(fn () => $equipe->fresh()->demanderLesFrais($this->president));
    $this->ouvrirEtPayer = fn (Paiement $paiement) => ($this->dans)(function () use ($paiement): void {
        Paiements::ouvrir($paiement, $this->president);
        app(PasserelleTest::class)->simuler($paiement, true);
    });
});

test('le président inscrit son équipe, paie, et l’équipe est inscrite', function () {
    entrerDansLEspaceEquipe($this->president, $this->organisation);
    $page = Livewire::test(CreateEquipe::class)
        ->fillForm(['tournoi_id' => $this->tournoi->id, 'nom' => 'Lions', 'telephone' => '07 01 02 03 04', 'reglement' => true])->call('create')->assertHasNoFormErrors();

    $equipe = ($this->dans)(fn () => Equipe::query()->sole());
    $paiement = ($this->dans)(fn () => Paiement::query()->sole());
    $page->assertRedirect(PagePaiement::urlDe($paiement));
    expect($equipe->statut)->toBe(StatutEquipe::EnAttente)->and($paiement->montant)->toBe(5000)->and($paiement->objet)->toBe('inscriptions');

    Livewire::test(ViewEquipe::class, ['record' => $equipe->ulid])->assertSee('5 000 F CFA à payer')->callAction('payerLesFrais')->assertRedirect(PagePaiement::urlDe($paiement));
    Livewire::withQueryParams(['reference' => $paiement->reference])->test(PagePaiement::class)->assertSee('Inscription de Lions')->callAction('payer')->callAction('simulerReussi');

    expect($equipe->fresh()->statut)->toBe(StatutEquipe::Inscrite)->and($equipe->fresh()->decision_at)->not->toBeNull()
        ->and(($this->dans)(fn () => Ecriture::query()->sole()->brut))->toBe(5000);
    Livewire::test(ViewEquipe::class, ['record' => $equipe->ulid])->assertSee('Payés en ligne')->assertActionHidden('payerLesFrais')->assertActionHidden('retirer');
});

test('annuler le paiement retire l’équipe et la page de paiement reste lisible', function () {
    $equipe = ($this->inscrire)();
    $paiement = ($this->demander)($equipe);
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::withQueryParams(['reference' => $paiement->reference])->test(PagePaiement::class)->callAction('annuler')->assertHasNoActionErrors();
    expect(($this->dans)(fn () => Equipe::query()->count()))->toBe(0)->and($paiement->fresh()->statut)->toBe(StatutPaiement::Annule)
        ->and(SuppressionCompte::historique($this->president))->toHaveKey('paiement(s)', 1);
    Livewire::withQueryParams(['reference' => $paiement->reference])->test(PagePaiement::class)->assertSee('Inscriptions : achat retiré');
});

test('l’organisation qui inscrit elle-même ferme la demande de paiement', function () {
    $equipe = ($this->inscrire)();
    $paiement = ($this->demander)($equipe);
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ListEquipes::class)->assertSee('Paiement en ligne attendu')->callTableAction('inscrire', $equipe);

    expect($equipe->fresh()->statut)->toBe(StatutEquipe::Inscrite)->and($paiement->fresh()->statut)->toBe(StatutPaiement::Annule)
        ->and(($this->dans)(fn () => Ecriture::query()->count()))->toBe(0);
});

test('un paiement confirmé au même moment l’emporte sur un refus, un retrait ou une suppression', function (Closure $decision) {
    $equipe = ($this->inscrire)();
    ($this->ouvrirEtPayer)(($this->demander)($equipe));

    expect(fn () => ($this->dans)(fn () => $decision($equipe->fresh())))->toThrow(RegleTournoiEnfreinte::class, 'confirmé')
        ->and($equipe->fresh()->statut)->toBe(StatutEquipe::Inscrite);
})->with([
    'refus' => [fn (Equipe $equipe) => $equipe->changerStatut(StatutEquipe::Refusee)],
    'retrait' => [fn (Equipe $equipe) => $equipe->annuler()],
]);

test('une équipe payée puis refusée se rembourse, avec l’écriture inverse', function () {
    $equipe = ($this->inscrire)();
    $paiement = ($this->demander)($equipe);
    ($this->ouvrirEtPayer)($paiement);
    ($this->dans)(fn () => Paiements::verifier($paiement->fresh()));
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ListEquipes::class)->assertSee('Frais payés en ligne')->assertTableActionHidden('rembourse', $equipe)
        ->callTableAction('refuser', $equipe, ['motif' => 'Dossier incomplet.']);
    Livewire::test(ListEquipes::class)->callTableAction('rembourse', $equipe);

    expect($paiement->fresh()->statut)->toBe(StatutPaiement::Rembourse)->and(($this->dans)(fn () => (int) Ecriture::query()->sum('net')))->toBe(0);
});

test('un nouveau montant remplace la demande en attente, et un tournoi clos ne se paie plus', function () {
    $equipe = ($this->inscrire)();
    $ancienne = ($this->demander)($equipe);
    ($this->dans)(fn () => $this->tournoi->update(['montant_inscription' => 8000]));
    $nouvelle = ($this->demander)($equipe);

    expect($ancienne->fresh()->statut)->toBe(StatutPaiement::Annule)->and($nouvelle->montant)->toBe(8000);
    ($this->dans)(fn () => $this->tournoi->forceFill(['statut' => StatutTournoi::EnCours])->saveQuietly());
    expect(($this->dans)(fn () => $equipe->fresh()->motifNonPayable()))->toContain('closes');
});

test('sans paiement en ligne dans le forfait, l’organisation valide comme avant', function () {
    $forfait = Forfait::query()->create(['slug' => 'sans-vente', 'nom' => 'Sans vente', 'fonctions' => [Fonction::InscriptionEquipes->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();
    $equipe = ($this->inscrire)();

    expect(($this->dans)(fn () => $equipe->fresh()->fraisAPayerEnLigne()))->toBeFalse();
    ($this->dans)(fn () => $equipe->fresh()->changerStatut(StatutEquipe::Inscrite));
    expect($equipe->fresh()->statut)->toBe(StatutEquipe::Inscrite);
});
