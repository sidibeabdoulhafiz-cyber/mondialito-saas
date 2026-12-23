<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutPaiement;
use App\Filament\Equipe\Pages\PagePaiement;
use App\Filament\Equipe\Pages\Votes as PageVotes;
use App\Filament\Organisateur\Resources\Votes\Pages\CreateVote;
use App\Filament\Organisateur\Resources\Votes\Pages\EditVote;
use App\Models\Ecriture;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoteParticipation;
use App\Support\Paiements\Paiements;
use App\Support\Votes\Votes;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->votant = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);

    [$this->vote, $this->awa, $this->moussa] = dansOrganisation($this->organisation, function (): array {
        $vote = Vote::query()->create(['titre' => 'Meilleur joueur', 'prix_voix' => 200, 'max_voix_par_achat' => 20, 'est_publie' => true]);

        return [$vote, $vote->candidats()->create(['nom' => 'Awa Koné', 'ordre' => 1]), $vote->candidats()->create(['nom' => 'Moussa Traoré', 'ordre' => 2])];
    });
    $this->totaux = fn (): array => dansOrganisation($this->organisation, fn () => $this->vote->totaux());
    $this->acheter = fn (int $voix): VoteParticipation => dansOrganisation($this->organisation, fn () => Votes::voter($this->vote->fresh(), $this->awa, $this->votant, $voix));
});

test('les voix achetées ne comptent qu’une fois le paiement confirmé', function () {
    entrerDansLEspaceEquipe($this->votant, $this->organisation);
    Livewire::test(PageVotes::class)->assertSee('200 F CFA la voix')->callAction('voter', data: ['voix' => 5], arguments: ['candidat' => $this->awa->id])->assertHasNoActionErrors();

    $paiement = dansOrganisation($this->organisation, fn () => Paiement::query()->sole());
    expect($paiement->montant)->toBe(1000)->and($paiement->objet)->toBe('votes')->and(($this->totaux)())->toBe([]);
    Livewire::test(PageVotes::class)->assertSee('Payer ou annuler : 5 voix pour Awa Koné');

    Livewire::withQueryParams(['reference' => $paiement->reference])->test(PagePaiement::class)
        ->assertSee('5 voix pour Awa Koné')->callAction('payer')->callAction('simulerReussi');

    expect(($this->totaux)())->toBe([$this->awa->id => 5])->and($paiement->fresh()->statut)->toBe(StatutPaiement::Valide)
        ->and(dansOrganisation($this->organisation, fn () => Ecriture::query()->sole()->brut))->toBe(1000);

    // Plusieurs achats sont permis, et une nouvelle vérification ne recompte rien.
    dansOrganisation($this->organisation, fn () => Paiements::verifier($paiement->fresh()));
    ($this->acheter)(2);
    expect(($this->totaux)())->toBe([$this->awa->id => 5]);
    Livewire::test(PageVotes::class)->assertSee('5 pour Awa Koné.');
});

test('un achat annulé ne compte jamais, et un vote clos ne se paie plus', function () {
    $annule = ($this->acheter)(3);
    dansOrganisation($this->organisation, fn () => Paiements::annulerParClient($annule->paiements()->sole(), $this->votant));
    expect($annule->fresh()->statut)->toBe('annulee');

    $tardif = ($this->acheter)(3);
    dansOrganisation($this->organisation, fn () => $this->vote->update(['fin_at' => now()->subMinute()]));
    expect(fn () => dansOrganisation($this->organisation, fn () => Paiements::ouvrir($tardif->paiements()->sole(), $this->votant)))
        ->toThrow(ValidationException::class, 'Le vote est clos : ces voix ne peuvent plus être payées.')
        ->and(($this->totaux)())->toBe([]);
});

test('le nombre de voix, le forfait et le prestataire sont vérifiés par le serveur', function () {
    foreach ([0, -5, 21] as $voix) {
        expect(fn () => ($this->acheter)($voix))->toThrow(ValidationException::class, 'Choisissez entre 1 et 20 voix.');
    }

    config(['paiements.test' => false]);
    expect(fn () => ($this->acheter)(1))->toThrow(ValidationException::class, 'Le paiement des voix n’est pas ouvert dans cette organisation.');
    config(['paiements.test' => true]);

    $forfait = Forfait::query()->create(['slug' => 'sans-vente', 'nom' => 'Sans vente', 'fonctions' => [Fonction::VotesGratuits->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();
    expect(fn () => ($this->acheter)(1))->toThrow(ValidationException::class, 'Le paiement des voix n’est pas ouvert dans cette organisation.')
        ->and(dansOrganisation($this->organisation, fn () => VoteParticipation::query()->count()))->toBe(0);
});

test('l’organisateur fixe le prix, qui ne change plus après la première voix', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(CreateVote::class)->fillForm(['titre' => 'Plus beau but', 'prix_voix' => 100])->call('create')->assertHasFormErrors(['prix_voix']);
    Livewire::test(CreateVote::class)->fillForm(['titre' => 'Plus beau but', 'prix_voix' => 500, 'max_voix_par_achat' => 10])->call('create')->assertHasNoFormErrors();
    expect(dansOrganisation($this->organisation, fn () => Vote::query()->where('titre', 'Plus beau but')->sole()->prix_voix))->toBe(500);

    ($this->acheter)(1);
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(EditVote::class, ['record' => $this->vote->getRouteKey()])->assertFormFieldIsDisabled('prix_voix')
        ->fillForm(['titre' => 'Joueur du tournoi'])->call('save')->assertHasNoFormErrors();
    expect($this->vote->fresh()->prix_voix)->toBe(200)->and($this->vote->fresh()->titre)->toBe('Joueur du tournoi');

    $this->get('http://toumodi.'.config('app.domaine').'/votes/meilleur-joueur')->assertOk()->assertSee('200 F CFA la voix');
});
