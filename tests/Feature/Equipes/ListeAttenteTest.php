<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Pages\MonEspace;
use App\Filament\Equipe\Resources\Equipes\Pages\CreateEquipe;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Mail\PlaceLiberee;
use App\Models\EmailJournal;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Equipes\ListeAttente;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->president, RoleOrganisation::PresidentEquipe)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->dans = fn (callable $action): mixed => dansOrganisation($this->organisation, $action);
    $this->tournoi = ($this->dans)(fn () => Tournoi::factory()->create(['nom' => 'Coupe', 'statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2, 'montant_inscription' => 0]));
    $this->placees = ($this->dans)(fn () => Equipe::factory()->count(4)->create(['tournoi_id' => $this->tournoi->id]));
    $this->inscrire = function (string $nom, ?User $president = null): Equipe {
        $president ??= tap(User::factory()->create(), fn (User $user) => $this->organisation->ajouterMembre($user, RoleOrganisation::PresidentEquipe));

        return ($this->dans)(fn () => $this->tournoi->fresh()->inscrireUneEquipe($president, ['nom' => $nom, 'telephone' => '07 01 02 03 04']));
    };
});

test('tournoi complet : l’équipe entre en liste d’attente et voit son rang', function () {
    ($this->inscrire)('Première');
    entrerDansLEspaceEquipe($this->president, $this->organisation);
    Livewire::test(MonEspace::class)->assertSee('Rejoindre la liste d’attente');
    Livewire::test(CreateEquipe::class)->fillForm(['tournoi_id' => $this->tournoi->id, 'nom' => 'Lions', 'telephone' => '07 01 02 03 04', 'reglement' => true])->call('create')
        ->assertHasNoFormErrors()->assertNotified('Le tournoi est complet : votre équipe est en liste d’attente.');

    $equipe = ($this->dans)(fn () => Equipe::query()->where('nom', 'Lions')->sole());
    expect($equipe->statut)->toBe(StatutEquipe::ListeAttente)->and(($this->dans)(fn () => ListeAttente::rang($equipe)))->toBe(2)
        ->and(($this->dans)(fn () => $this->tournoi->placesRestantes()))->toBe(0);
    Livewire::test(ViewEquipe::class, ['record' => $equipe->ulid])->assertSee('Rang dans la liste d’attente')->assertActionVisible('retirer');

    $this->get('http://toumodi.'.config('app.domaine').'/tournois/'.$this->tournoi->slug)->assertOk()->assertSee('Rejoindre la liste d’attente');
});

test('la place libérée va à la première équipe, prévenue par e-mail', function (Closure $liberer) {
    $premiere = ($this->inscrire)('Première', $this->president);
    $seconde = ($this->inscrire)('Seconde');
    ($this->dans)(fn () => $liberer($this));

    expect($premiere->fresh()->statut)->toBe(StatutEquipe::EnAttente)->and($seconde->fresh()->statut)->toBe(StatutEquipe::ListeAttente);
    Mail::assertSent(PlaceLiberee::class, 1);
    Mail::assertSent(PlaceLiberee::class, fn (PlaceLiberee $mail): bool => $mail->hasTo($this->president->email) && str_contains($mail->render(), 'Première'));
    expect(($this->dans)(fn () => EmailJournal::query()->where('modele', 'PlaceLiberee')->count()))->toBe(1);
})->with([
    'équipe refusée' => [fn ($test) => $test->placees[0]->fresh()->changerStatut(StatutEquipe::Refusee)],
    'inscription retirée' => [fn ($test) => $test->placees[0]->fresh()->annuler()],
    'inscriptions rouvertes avec une place de plus' => [function ($test) {
        $test->tournoi->fresh()->forceFill(['statut' => StatutTournoi::Brouillon])->saveQuietly();
        $test->tournoi->fresh()->forceFill(['max_equipes' => 5])->save();
        $test->tournoi->fresh()->forceFill(['statut' => StatutTournoi::Ouvert])->save();
    }],
]);

test('l’organisation ne dépasse pas le maximum, et rien n’avance une fois les inscriptions closes', function () {
    $equipe = ($this->inscrire)('Première');
    foreach ([StatutEquipe::Inscrite, StatutEquipe::EnAttente] as $statut) {
        expect(fn () => ($this->dans)(fn () => $equipe->fresh()->changerStatut($statut)))->toThrow(RegleTournoiEnfreinte::class, 'Le tournoi est complet');
    }

    ($this->dans)(fn () => $this->tournoi->forceFill(['statut' => StatutTournoi::EnCours])->saveQuietly());
    ($this->dans)(fn () => $this->placees[0]->fresh()->changerStatut(StatutEquipe::Refusee));
    expect($equipe->fresh()->statut)->toBe(StatutEquipe::ListeAttente);
    Mail::assertNotSent(PlaceLiberee::class);
});
