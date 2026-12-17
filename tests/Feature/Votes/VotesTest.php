<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Equipe\Pages\Votes as PageVotes;
use App\Filament\Organisateur\Resources\Votes\Pages\EditVote;
use App\Filament\Organisateur\Resources\Votes\RelationManagers\CandidatsRelationManager;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\User;
use App\Models\Vote;
use App\Support\Votes\Votes;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);

    [$this->vote, $this->awa, $this->moussa] = dansOrganisation($this->organisation, function (): array {
        $vote = Vote::query()->create(['titre' => 'Meilleur joueur du tournoi']);

        return [$vote, $vote->candidats()->create(['nom' => 'Awa Koné', 'precision' => 'Lions', 'ordre' => 1]), $vote->candidats()->create(['nom' => 'Moussa Traoré', 'ordre' => 2])];
    });
});

test('l\'organisateur publie un vote d\'au moins deux candidats', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    $seul = dansOrganisation($this->organisation, fn () => tap(Vote::query()->create(['titre' => 'Plus beau but']), fn (Vote $vote) => $vote->candidats()->create(['nom' => 'Ali'])));

    Livewire::test(EditVote::class, ['record' => $seul->getRouteKey()])->callAction('publier')
        ->assertNotified('Ajoutez au moins deux candidats avant de publier.');
    expect($seul->fresh()->est_publie)->toBeFalse();

    Livewire::test(EditVote::class, ['record' => $this->vote->getRouteKey()])->callAction('publier')->assertNotified('Vote publié sur le site.');
    expect($this->vote->fresh()->est_publie)->toBeTrue()->and($this->vote->slug)->toBe('meilleur-joueur-du-tournoi');

    Livewire::test(CandidatsRelationManager::class, ['ownerRecord' => $this->vote, 'pageClass' => EditVote::class])
        ->assertSee('Awa Koné')->assertSee('Moussa Traoré');
});

test('une seule voix par compte, et seulement quand le vote est ouvert', function () {
    $votant = User::factory()->create();
    dansOrganisation($this->organisation, fn () => $this->vote->forceFill(['est_publie' => true, 'debut_at' => now()->addDay()])->save());

    expect(fn () => dansOrganisation($this->organisation, fn () => Votes::voter($this->vote->fresh(), $this->awa, $votant)))
        ->toThrow(ValidationException::class, 'Le vote n’est pas encore ouvert.');

    dansOrganisation($this->organisation, fn () => $this->vote->forceFill(['debut_at' => null])->save());
    dansOrganisation($this->organisation, fn () => Votes::voter($this->vote->fresh(), $this->awa, $votant));

    expect(fn () => dansOrganisation($this->organisation, fn () => Votes::voter($this->vote->fresh(), $this->moussa, $votant)))
        ->toThrow(ValidationException::class, 'Vous avez déjà voté. Une seule voix par compte.');

    dansOrganisation($this->organisation, fn () => $this->vote->forceFill(['fin_at' => now()->subMinute()])->save());
    expect(fn () => dansOrganisation($this->organisation, fn () => Votes::voter($this->vote->fresh(), $this->moussa, User::factory()->create())))
        ->toThrow(ValidationException::class, 'Le vote est clos.')
        ->and(dansOrganisation($this->organisation, fn () => $this->vote->totaux()))->toBe([$this->awa->id => 1]);
});

test('le votant vote depuis l\'espace équipe ; la page publique montre les résultats', function () {
    dansOrganisation($this->organisation, fn () => $this->vote->forceFill(['est_publie' => true])->save());
    $votant = User::factory()->create();
    entrerDansLEspaceEquipe($votant, $this->organisation);

    Livewire::test(PageVotes::class)->assertSee('Meilleur joueur du tournoi')
        ->callAction('voter', arguments: ['candidat' => $this->moussa->id])
        ->assertNotified('Merci ! Votre voix pour Moussa Traoré est enregistrée.');

    Livewire::test(PageVotes::class)->assertSee('Vous avez voté pour Moussa Traoré.');

    $this->get('http://toumodi.'.config('app.domaine').'/votes/meilleur-joueur-du-tournoi')->assertOk()
        ->assertSee('Résultats')->assertSee('Moussa Traoré : 1 voix, 100 %')->assertSee('Voter');
});

test('un vote non publié, ou sans la fonction dans le forfait, reste fermé', function () {
    $this->get('http://toumodi.'.config('app.domaine').'/votes/meilleur-joueur-du-tournoi')->assertNotFound();

    dansOrganisation($this->organisation, fn () => $this->vote->forceFill(['est_publie' => true])->save());
    $forfait = Forfait::query()->create(['slug' => 'sans-votes', 'nom' => 'Sans votes', 'fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();

    $this->get('http://toumodi.'.config('app.domaine').'/votes/meilleur-joueur-du-tournoi')->assertNotFound();
    expect(fn () => dansOrganisation($this->organisation, fn () => Votes::voter($this->vote->fresh(), $this->awa, User::factory()->create())))
        ->toThrow(ValidationException::class, 'Les votes ne sont pas ouverts dans cette organisation.');
});
