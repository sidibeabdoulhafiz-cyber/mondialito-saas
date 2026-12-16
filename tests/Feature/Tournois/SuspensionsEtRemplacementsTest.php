<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\TypeCarton;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Filament\Equipe\Resources\Equipes\RelationManagers\JoueursRelationManager as EffectifDuPresident;
use App\Filament\Organisateur\Resources\Rencontres\Pages\FeuilleDuMatch;
use App\Models\Carton;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use App\Support\Tournois\Suspensions;
use Illuminate\Support\Collection;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->president, RoleOrganisation::PresidentEquipe);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $this->tournoi->id]);
        Poules::creer($this->tournoi, 1);
        Poules::tirer($this->tournoi, $this->admin);
        MatchsDePoule::generer($this->tournoi);
        $this->tournoi->changerStatut(StatutTournoi::EnCours);

        $this->premier = $this->tournoi->rencontres()->orderBy('id')->first();
        $this->equipe = $this->premier->equipeDomicile;
        $this->equipe->forceFill(['president_id' => $this->president->id])->save();
        $this->second = $this->tournoi->rencontres()->where('id', '>', $this->premier->id)
            ->where(fn ($q) => $q->where('equipe_domicile_id', $this->equipe->id)->orWhere('equipe_exterieur_id', $this->equipe->id))
            ->orderBy('id')->first();

        foreach ($this->tournoi->equipes()->get() as $equipe) {
            Joueur::factory()->count(3)->create(['equipe_id' => $equipe->id]);
        }

        $this->joueurs = $this->equipe->joueurs()->orderBy('id')->get();
        Resultats::demarrer($this->premier);
    });
});

test('un joueur exclu est suspendu pour le match suivant de son équipe, puis il rejoue', function () {
    $exclu = $this->joueurs[0];
    $carton = dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->premier->fresh(), $exclu->id, 30, TypeCarton::Rouge));

    expect(dansOrganisation($this->organisation, fn () => Suspensions::pour($this->second)->keys()->all()))->toBe([$exclu->id]);

    dansOrganisation($this->organisation, function (): void {
        Resultats::enregistrerScore($this->premier->fresh(), 0, 0, true);
        Resultats::demarrer($this->second->fresh());
    });

    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterBut($this->second->fresh(), $exclu->id, 10)))
        ->toThrow(RegleTournoiEnfreinte::class, $exclu->nomComplet().' est suspendu pour ce match (exclu lors du match '.$this->premier->numero.').')
        ->and(dansOrganisation($this->organisation, fn () => collect(FeuilleDeMatch::joueursDuMatch($this->second))->flatMap(fn ($options) => array_keys($options))->all()))
        ->not->toContain($exclu->id);

    // Le troisième match de l'équipe : la suspension est purgée.
    $troisieme = dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()->where('id', '>', $this->second->id)
        ->where(fn ($q) => $q->where('equipe_domicile_id', $this->equipe->id)->orWhere('equipe_exterieur_id', $this->equipe->id))->orderBy('id')->first());
    expect(dansOrganisation($this->organisation, fn () => Suspensions::pour($troisieme)->has($exclu->id)))->toBeFalse();

    // Annuler le carton lève la suspension.
    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::annuler(Carton::query()->findOrFail($carton->id), 'Erreur sur le numéro du joueur'));
    expect(dansOrganisation($this->organisation, fn () => Suspensions::pour($this->second)->isEmpty()))->toBeTrue();
});

test('un jaune seul ne suspend pas ; le deuxième jaune, si', function () {
    $joueur = $this->joueurs[1];
    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->premier->fresh(), $joueur->id, 10, TypeCarton::Jaune));
    expect(dansOrganisation($this->organisation, fn () => Suspensions::pour($this->second)->isEmpty()))->toBeTrue();

    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->premier->fresh(), $joueur->id, 70, TypeCarton::DeuxiemeJaune));
    expect(dansOrganisation($this->organisation, fn () => Suspensions::pour($this->second)->has($joueur->id)))->toBeTrue();
});

test('le président voit ses joueurs suspendus pour le prochain match', function () {
    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::ajouterCarton($this->premier->fresh(), $this->joueurs[0]->id, 30, TypeCarton::Rouge);
        Resultats::enregistrerScore($this->premier->fresh(), 0, 0, true);
    });

    entrerDansLEspaceEquipe($this->president, $this->organisation);
    Livewire::test(EffectifDuPresident::class, ['ownerRecord' => $this->equipe->fresh(), 'pageClass' => ViewEquipe::class])
        ->assertSee('Suspendu pour le prochain match ('.$this->second->numero.') : '.$this->joueurs[0]->nomComplet());
});

test('remplacement : deux joueurs différents de la même équipe, sans doublon', function () {
    $adversaire = dansOrganisation($this->organisation, fn () => Joueur::query()->where('equipe_id', $this->premier->equipe_exterieur_id)->first());

    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::remplacement($this->premier->fresh(), $this->joueurs[0]->id, $adversaire->id, 60)))
        ->toThrow(RegleTournoiEnfreinte::class, 'un autre joueur de la même équipe');

    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::remplacement($this->premier->fresh(), $this->joueurs[0]->id, $this->joueurs[2]->id, 60, 'c0c0c0c0-0000-4000-8000-000000000001');
        FeuilleDeMatch::remplacement($this->premier->fresh(), $this->joueurs[0]->id, $this->joueurs[2]->id, 60, 'c0c0c0c0-0000-4000-8000-000000000001');
    });

    $remplacements = dansOrganisation($this->organisation, fn () => $this->premier->evenements()->where('type', 'remplacement')->get());
    expect($remplacements)->toHaveCount(1)
        ->and($remplacements[0]->joueur_entrant_id)->toBe($this->joueurs[2]->id);
});

test('depuis la page : incident inscrit puis annulé, la trace reste au journal', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(FeuilleDuMatch::class, ['record' => $this->premier->ulid])
        ->callAction('incident', ['details' => 'Envahissement du terrain par des supporters', 'minute' => 75])
        ->assertNotified('Incident inscrit.')
        ->assertSee('75’ · Incident · Envahissement du terrain par des supporters');

    $incident = dansOrganisation($this->organisation, fn () => $this->premier->evenements()->where('type', 'incident')->sole());
    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::annulerEvenement($incident, 'Saisi sur le mauvais match'));

    expect($incident->fresh()->annule_at)->not->toBeNull()
        ->and(dansOrganisation($this->organisation, fn () => $this->premier->evenements()->where('type', 'correction')->value('motif')))->toBe('Saisi sur le mauvais match');

    Livewire::test(FeuilleDuMatch::class, ['record' => $this->premier->ulid])
        ->assertDontSee('75’ · Incident');
});

/**
 * Matchs de l'équipe dans l'ordre du calendrier.
 *
 * @return Collection<int, Rencontre>
 */
function matchsDeLEquipe(Tournoi $tournoi, Equipe $equipe)
{
    return dansOrganisation($tournoi->organisation, fn () => $tournoi->rencontres()
        ->where(fn ($q) => $q->where('equipe_domicile_id', $equipe->id)->orWhere('equipe_exterieur_id', $equipe->id))
        ->orderBy('id')->get());
}

test('cumul de jaunes : suspendu au match qui suit le 2e jaune, si le règlement le prévoit', function () {
    $joueur = $this->joueurs[0];
    $matchs = matchsDeLEquipe($this->tournoi, $this->equipe);

    dansOrganisation($this->organisation, function () use ($joueur, $matchs): void {
        FeuilleDeMatch::ajouterCarton($matchs[0]->fresh(), $joueur->id, 10, TypeCarton::Jaune);
        Resultats::enregistrerScore($matchs[0]->fresh(), 1, 0, true);
        Resultats::demarrer($matchs[1]->fresh());
        FeuilleDeMatch::ajouterCarton($matchs[1]->fresh(), $joueur->id, 20, TypeCarton::Jaune);
        Resultats::enregistrerScore($matchs[1]->fresh(), 1, 0, true);
    });

    // Sans règle de cumul : pas de suspension.
    expect(dansOrganisation($this->organisation, fn () => Suspensions::pour($matchs[2]->fresh())->isEmpty()))->toBeTrue();

    dansOrganisation($this->organisation, fn () => Tournoi::query()->whereKey($this->tournoi->id)->update(['jaunes_avant_suspension' => 2]));

    expect(dansOrganisation($this->organisation, fn () => Suspensions::raison($matchs[2]->fresh(), $joueur->id)))
        ->toBe('2 cartons jaunes cumulés, le dernier au match '.$matchs[1]->numero)
        // Après le match 1, il n'avait qu'un jaune : pas suspendu au match 2.
        ->and(dansOrganisation($this->organisation, fn () => Suspensions::pour($matchs[1]->fresh())->has($joueur->id)))->toBeFalse();

    $this->get('http://'.$this->organisation->slug.'.'.config('app.domaine').'/tournois/'.$this->tournoi->slug.'/comment-se-joue')
        ->assertSee('Un joueur qui cumule 2 cartons jaunes manque aussi le match suivant.');
});

test('le jaune suivi d\'une exclusion dans le même match ne compte pas au cumul', function () {
    $joueur = $this->joueurs[0];
    dansOrganisation($this->organisation, function () use ($joueur): void {
        Tournoi::query()->whereKey($this->tournoi->id)->update(['jaunes_avant_suspension' => 2]);
        FeuilleDeMatch::ajouterCarton($this->premier->fresh(), $joueur->id, 10, TypeCarton::Jaune);
        FeuilleDeMatch::ajouterCarton($this->premier->fresh(), $joueur->id, 60, TypeCarton::DeuxiemeJaune);
    });

    expect(dansOrganisation($this->organisation, fn () => Suspensions::jaunesCumules($this->premier, $joueur->id)))->toBe(0)
        ->and(dansOrganisation($this->organisation, fn () => Suspensions::raison($this->second->fresh(), $joueur->id)))
        ->toBe('exclu lors du match '.$this->premier->numero);
});
