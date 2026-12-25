<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Filament\Equipe\Resources\Equipes\RelationManagers\JoueursRelationManager;
use App\Mail\LicencesEmises;
use App\Models\CommandeLicence;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\Joueur;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Comptes\ExportCompte;
use App\Support\Comptes\SuppressionCompte;
use App\Support\Licences\VenteLicences;
use App\Support\Paiements\Paiements;
use App\Support\Paiements\PasserelleTest;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Mail::fake();
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->organisation->ajouterMembre($this->president, RoleOrganisation::PresidentEquipe);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'licences_gratuites' => 1, 'prix_licence' => 2000]);
        $this->equipe = Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id, 'president_id' => $this->president->id]);
        $this->joueurs = Joueur::factory()->count(4)->sequence(['nom' => 'Aka'], ['nom' => 'Bamba'], ['nom' => 'Cissé'], ['nom' => 'Diallo'])->create(['equipe_id' => $this->equipe->id]);
    });
    $this->dans = fn (callable $action): mixed => dansOrganisation($this->organisation, $action);
    $this->payer = fn (CommandeLicence $commande): Paiement => ($this->dans)(function () use ($commande): Paiement {
        $paiement = $commande->paiements()->sole();
        Paiements::ouvrir($paiement, $this->president);
        app(PasserelleTest::class)->simuler($paiement, true);

        return Paiements::verifier($paiement);
    });
    $this->effectif = function () {
        entrerDansLEspaceEquipe($this->president, $this->organisation);

        return Livewire::test(JoueursRelationManager::class, ['ownerRecord' => $this->equipe->fresh(), 'pageClass' => ViewEquipe::class]);
    };
});

test('les licences offertes d’abord, puis le paiement des autres, actives une fois payées', function () {
    ($this->effectif)()->assertSee('licence supplémentaire : 2')
        ->callAction(TestAction::make('acheterLicences')->table(), ['joueurs' => $this->joueurs->take(3)->modelKeys()])->assertHasNoActionErrors();

    $commande = ($this->dans)(fn () => CommandeLicence::query()->sole());
    expect($commande->quantite)->toBe(2)->and($commande->montant)->toBe(4000)
        ->and($commande->joueurs)->toBe($this->joueurs->slice(1, 2)->pluck('id')->values()->all())
        ->and(($this->dans)(fn () => Licence::query()->count()))->toBe(1);
    ($this->effectif)()->assertSee('Paiement en cours')->assertSee('Payer ou annuler : 2 licence(s)');

    ($this->payer)($commande);
    expect($commande->fresh()->statut)->toBe('payee')
        ->and(($this->dans)(fn () => Licence::query()->where('est_gratuit', false)->pluck('joueur_id')->all()))->toBe($commande->joueurs)
        ->and(($this->dans)(fn () => Licence::reserve($this->equipe, $this->tournoi)))->toBe(0);
    Mail::assertSent(LicencesEmises::class, fn (LicencesEmises $mail): bool => $mail->hasTo($this->president->email) && $mail->licences->count() === 2);
    Mail::assertSent(LicencesEmises::class, 2);
});

test('les licences achetées d’avance attendent dans la réserve puis s’attribuent', function () {
    ($this->effectif)()->callAction(TestAction::make('acheterLicences')->table(), ['joueurs' => [], 'quantite' => 2])->assertHasNoActionErrors();
    $commande = ($this->dans)(fn () => CommandeLicence::query()->sole());
    expect(($this->dans)(fn () => VenteLicences::disponibles($this->equipe)))->toBe(1);

    ($this->payer)($commande);
    ($this->effectif)()->assertSee('achetées à attribuer : 2')->callAction(TestAction::make('obtenirLicences')->table())->assertNotified();

    expect(($this->dans)(fn () => Licence::query()->where('est_gratuit', true)->count()))->toBe(1)
        ->and(($this->dans)(fn () => Licence::query()->where('est_gratuit', false)->count()))->toBe(2)
        ->and(($this->dans)(fn () => VenteLicences::disponibles($this->equipe)))->toBe(0);
    ($this->effectif)()->assertSee('Acheter la licence');
});

test('un joueur licencié entre-temps laisse sa licence payée en réserve', function () {
    ($this->dans)(fn () => VenteLicences::obtenir($this->equipe, $this->president, [$this->joueurs[0]->id]));
    $commande = ($this->dans)(fn () => VenteLicences::obtenir($this->equipe, $this->president, [$this->joueurs[1]->id])['commande']);
    ($this->dans)(fn () => Licence::creerPour($this->equipe, $this->tournoi, $this->joueurs[1]->id));
    ($this->payer)($commande);

    expect(($this->dans)(fn () => Licence::query()->count()))->toBe(2)->and(($this->dans)(fn () => Licence::reserve($this->equipe, $this->tournoi)))->toBe(1);
});

test('le plafond du tournoi compte aussi les commandes en attente ; annuler les libère', function () {
    ($this->dans)(fn () => $this->tournoi->update(['licences_supplementaires_max' => 2]));
    $equipe = $this->equipe->fresh();
    $commande = ($this->dans)(fn () => VenteLicences::acheter($equipe, $this->president, 2));

    expect(fn () => ($this->dans)(fn () => VenteLicences::acheter($equipe, $this->president, 1)))
        ->toThrow(ValidationException::class, 'Le maximum de licences payantes autorisé pour votre équipe est atteint.');

    ($this->dans)(fn () => Paiements::annulerParClient($commande->paiements()->sole(), $this->president));
    expect(($this->dans)(fn () => Licence::payantesRestantes($equipe, $equipe->tournoi)))->toBe(2);
});

test('ni une autre équipe, ni sans prix, ni sans la fonction du forfait', function () {
    $intrus = User::factory()->create();
    $this->organisation->ajouterMembre($intrus, RoleOrganisation::PresidentEquipe);
    expect(fn () => ($this->dans)(fn () => VenteLicences::acheter($this->equipe, $intrus, 1)))->toThrow(HttpException::class);

    $etranger = ($this->dans)(fn () => Joueur::factory()->create(['equipe_id' => Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id])->id]));
    expect(fn () => ($this->dans)(fn () => VenteLicences::obtenir($this->equipe, $this->president, [$etranger->id])))->toThrow(ValidationException::class);

    $forfait = Forfait::query()->create(['slug' => 'sans-vente', 'nom' => 'Sans vente', 'fonctions' => [Fonction::Licences->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();
    expect(fn () => ($this->dans)(fn () => VenteLicences::acheter($this->equipe->fresh(), $this->president, 1)))->toThrow(ValidationException::class, 'Les licences supplémentaires ne sont pas en vente');
    ($this->effectif)()->assertActionHidden(TestAction::make('acheterLicences')->table());

    $this->organisation->forceFill(['forfait_id' => null])->save();
    ($this->dans)(fn () => $this->tournoi->update(['prix_licence' => 0]));
    expect(fn () => ($this->dans)(fn () => VenteLicences::acheter($this->equipe->fresh(), $this->president, 1)))->toThrow(ValidationException::class, 'Les licences supplémentaires ne sont pas en vente');
});

test('l’achat figure dans l’export du compte et empêche sa suppression définitive', function () {
    ($this->dans)(fn () => VenteLicences::acheter($this->equipe, $this->president, 1));
    $plateforme = User::factory()->create(['est_super_admin' => true]);

    expect(ExportCompte::donnees($this->president, $plateforme)['commandes_de_licences'])->toHaveCount(1)
        ->and(SuppressionCompte::historique($this->president))->toHaveKey('commande(s) de licences', 1)
        ->and($this->equipe->fresh()->motifNonAnnulable())->not->toBeNull();
});
