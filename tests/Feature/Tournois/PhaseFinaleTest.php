<?php

use App\Enums\ChoixRepechage;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Tournois\Pages\PhaseFinaleDuTournoi;
use App\Mail\ProgrammeEquipe;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\Barrages;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\PhaseFinale;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Qualification;
use App\Support\Tournois\Resultats;
use App\Support\Tournois\TableauPersonnalise;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * Tournoi de 4 poules de 4 (16 équipes), 2 qualifiés par poule : tableau de 8, quarts de finale.
 * Dans chaque poule, l'équipe tirée en position i bat toutes celles placées après elle (i buts d'écart).
 *
 * @param  array<string, mixed>  $attributs
 */
function tournoiAvecPoulesJouees(Organisation $organisation, User $admin, array $attributs = [], int $equipes = 16): Tournoi
{
    return dansOrganisation($organisation, function () use ($admin, $attributs, $equipes): Tournoi {
        $tournoi = Tournoi::factory()->create([
            'statut' => StatutTournoi::Ouvert, 'max_equipes' => $equipes, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2,
            'systeme_croisement' => SystemeCroisement::Rotation, ...$attributs,
        ]);
        Equipe::factory()->inscrite()->count($equipes)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, Poules::nombreConseille($tournoi));
        Poules::tirer($tournoi, $admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);

        foreach ($tournoi->poules()->with('equipes')->get() as $poule) {
            $ordre = $poule->equipes->pluck('id')->flip();
            foreach ($poule->rencontres()->get() as $rencontre) {
                $domicileDevant = $ordre[$rencontre->equipe_domicile_id] < $ordre[$rencontre->equipe_exterieur_id];
                Resultats::enregistrerScore($rencontre, $domicileDevant ? 3 : 0, $domicileDevant ? 0 : 3, true);
            }
        }

        return $tournoi->fresh();
    });
}

/**
 * Termine tous les matchs du dernier tour : l'équipe à domicile gagne.
 */
function jouerLeTour(Tournoi $tournoi): void
{
    dansOrganisation($tournoi->organisation, function () use ($tournoi): void {
        foreach (PhaseFinale::tours($tournoi)->last() as $rencontre) {
            Resultats::enregistrerScore($rencontre, 1, 0, true);
        }
    });
}

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
});

test('les deux premiers de chaque poule sont qualifiés, chacun avec son explication', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin);

    $places = dansOrganisation($this->organisation, fn () => Qualification::calculer($tournoi));

    expect($places)->toHaveCount(8)
        ->and(array_column($places, 'code'))->toBe(['1A', '2A', '1B', '2B', '1C', '2C', '1D', '2D'])
        ->and($places[0]['explication'])->toBe('1er de la Poule A');
});

test('pas de qualifiés tant que des matchs de poule restent à jouer', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin);
    dansOrganisation($this->organisation, fn () => Resultats::remettreAVenir($tournoi->rencontres()->first()));

    expect(fn () => dansOrganisation($this->organisation, fn () => Qualification::calculer($tournoi)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Il reste 1 match de poule à jouer');
});

test('les places libres vont aux meilleurs suivants', function () {
    // 3 poules de 4, 2 qualifiés : 6 directs, tableau de 8, 2 places libres pour les meilleurs 3es.
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin, ['choix_repechage' => ChoixRepechage::MeilleursSuivants], equipes: 12);

    $places = dansOrganisation($this->organisation, fn () => Qualification::calculer($tournoi));
    $repeches = array_values(array_filter($places, fn ($place) => $place['type'] === 'repeche'));

    expect($places)->toHaveCount(8)
        ->and(array_column($repeches, 'code'))->toBe(['R1', 'R2'])
        ->and(array_column($repeches, 'rang'))->toBe([3, 3])
        ->and($repeches[0]['explication'])->toContain('repêché (meilleurs suivants)');
});

test('le tableau se prépare en brouillon, invisible du public, puis se publie', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin);
    Mail::fake();
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(PhaseFinaleDuTournoi::class, ['record' => $tournoi->ulid])
        ->assertSee('1er de la Poule A')
        ->callAction('preparer')
        ->assertNotified('Brouillon prêt : 4 matchs au premier tour.')
        ->assertSee('Quarts de finale')
        ->assertSee('Brouillon');

    $quarts = dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->duTableau()->get());
    $adresse = 'http://'.$this->organisation->slug.'.'.config('app.domaine').'/tournois/'.$tournoi->slug;

    expect($quarts)->toHaveCount(4)
        ->and($quarts->pluck('numero')->all())->toBe(['QF1', 'QF2', 'QF3', 'QF4'])
        ->and($quarts->every(fn (Rencontre $r) => ! $r->est_publie))->toBeTrue();
    $this->get($adresse)->assertDontSee('Tableau final');

    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($quarts[0], 1, 0, true)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Publiez d’abord le tableau final.');

    Livewire::test(PhaseFinaleDuTournoi::class, ['record' => $tournoi->ulid])
        ->callAction('publier')
        ->assertNotified('Tableau final publié.');

    // Chaque président reçoit les matchs du tour publié (repris de Mondialito Sports : tirage publié).
    Mail::assertSent(ProgrammeEquipe::class, 8);
    Mail::assertSent(ProgrammeEquipe::class, fn (ProgrammeEquipe $mail): bool => $mail->contexte === 'Tableau publié : Quarts de finale');

    $this->get($adresse)->assertSee('Tableau final')->assertSee('Quarts de finale');
});

test('système « poule suivante » : 1er A contre 2e B, jamais deux équipes de la même poule', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin);
    dansOrganisation($this->organisation, fn () => PhaseFinale::preparer($tournoi));

    $places = collect($tournoi->fresh()->qualification)->keyBy('equipe_id');
    $quarts = dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->duTableau()->orderBy('ordre')->get());
    $codes = $quarts->map(fn (Rencontre $r) => $places[$r->equipe_domicile_id]['code'].'-'.$places[$r->equipe_exterieur_id]['code'])->all();

    expect($codes[0])->toBe('1A-2B')
        ->and($quarts->every(fn (Rencontre $r) => $places[$r->equipe_domicile_id]['poule'] !== $places[$r->equipe_exterieur_id]['poule']))->toBeTrue();
});

test('tableau défini : premier tour et tours suivants selon l\'organisation, jusqu\'au champion avec la 3e place', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin, [
        'systeme_croisement' => SystemeCroisement::Personnalise,
        'tableau_final' => TableauPersonnalise::MODELE_4_POULES,
        'petite_finale' => true,
    ]);

    dansOrganisation($this->organisation, function () use ($tournoi): void {
        PhaseFinale::preparer($tournoi);
        PhaseFinale::publier($tournoi);
    });
    $places = collect($tournoi->fresh()->qualification)->keyBy('code');
    $quarts = dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->duTableau()->orderBy('ordre')->get());

    expect([$quarts[0]->equipe_domicile_id, $quarts[0]->equipe_exterieur_id])->toBe([$places['1A']['equipe_id'], $places['2B']['equipe_id']]);

    jouerLeTour($tournoi);
    expect(dansOrganisation($this->organisation, fn () => PhaseFinale::tourSuivant($tournoi)))->toBe('Demi-finales créées.');

    // Demi 1 : vainqueur QF1 contre vainqueur QF3 (« 1-3, 2-4 »).
    $demi = dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->where('numero', 'DF1')->sole());
    expect([$demi->equipe_domicile_id, $demi->equipe_exterieur_id])->toBe([$quarts[0]->equipe_domicile_id, $quarts[2]->equipe_domicile_id]);

    jouerLeTour($tournoi);
    expect(dansOrganisation($this->organisation, fn () => PhaseFinale::tourSuivant($tournoi)))->toBe('Finale créée.');

    $derniers = dansOrganisation($this->organisation, fn () => PhaseFinale::tours($tournoi)->last());
    expect($derniers->pluck('numero')->sort()->values()->all())->toBe(['Finale', 'PF']);

    jouerLeTour($tournoi);
    $champion = dansOrganisation($this->organisation, fn () => $derniers->firstWhere('numero', 'Finale')->equipe_domicile_id);

    expect(dansOrganisation($this->organisation, fn () => PhaseFinale::tourSuivant($tournoi)))->toStartWith('Champion : ')
        ->and($tournoi->fresh()->champion_id)->toBe($champion);
});

test('un nul du tableau se tranche aux tirs au but, ou par l\'organisation', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin);
    dansOrganisation($this->organisation, function () use ($tournoi): void {
        PhaseFinale::preparer($tournoi);
        PhaseFinale::publier($tournoi);
    });
    [$premier, $deuxieme] = dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->duTableau()->orderBy('ordre')->get()->all());

    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($premier, 1, 1, true)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Match nul : indiquez le résultat des tirs au but');

    dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($premier, 1, 1, true, 4, 5));

    expect($premier->fresh()->vainqueurId())->toBe($premier->equipe_exterieur_id)
        ->and($premier->fresh()->score())->toBe('1 – 1 (tab 4-5)');

    dansOrganisation($this->organisation, function () use ($deuxieme): void {
        Resultats::declarerForfait($deuxieme, 'double', $deuxieme->equipe_exterieur_id);
        Resultats::designerVainqueur($deuxieme->fresh(), $deuxieme->equipe_domicile_id);
    });

    expect($deuxieme->fresh()->vainqueurId())->toBe($deuxieme->equipe_domicile_id);
});

test('le tour suivant attend tous les vainqueurs, puis fige le tour joué', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin);
    dansOrganisation($this->organisation, function () use ($tournoi): void {
        PhaseFinale::preparer($tournoi);
        PhaseFinale::publier($tournoi);
    });

    expect(fn () => dansOrganisation($this->organisation, fn () => PhaseFinale::tourSuivant($tournoi)))
        ->toThrow(RegleTournoiEnfreinte::class, '4 matchs de ce tour sans vainqueur');

    jouerLeTour($tournoi);
    dansOrganisation($this->organisation, fn () => PhaseFinale::tourSuivant($tournoi));
    $quart = dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->where('numero', 'QF1')->sole());

    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($quart, 0, 2, true)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Le tour suivant est déjà créé');
});

test('système libre : l\'organisation compose les duels', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin, ['systeme_croisement' => SystemeCroisement::Libre], equipes: 8);
    $ids = array_column(dansOrganisation($this->organisation, fn () => Qualification::calculer($tournoi)), 'equipe_id');

    expect(fn () => dansOrganisation($this->organisation, fn () => PhaseFinale::preparer($tournoi, [[$ids[0], $ids[1]], [$ids[0], $ids[2]]])))
        ->toThrow(RegleTournoiEnfreinte::class, 'Chaque qualifié doit figurer dans un seul duel');

    dansOrganisation($this->organisation, fn () => PhaseFinale::preparer($tournoi, [[$ids[0], $ids[3]], [$ids[2], $ids[1]]]));

    $demies = dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->duTableau()->orderBy('ordre')->get());
    expect($demies->map(fn (Rencontre $r) => [$r->equipe_domicile_id, $r->equipe_exterieur_id])->all())->toBe([[$ids[0], $ids[3]], [$ids[2], $ids[1]]])
        ->and($demies->pluck('numero')->all())->toBe(['DF1', 'DF2']);
});

test('supprimer la phase finale garde les poules ; impossible une fois un match joué', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin);
    dansOrganisation($this->organisation, function () use ($tournoi): void {
        PhaseFinale::preparer($tournoi);
        PhaseFinale::supprimer($tournoi);
    });

    expect(dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->duTableau()->count()))->toBe(0)
        ->and(dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->dePoule()->count()))->toBe(24)
        ->and($tournoi->fresh()->qualification)->toBeNull();

    dansOrganisation($this->organisation, function () use ($tournoi): void {
        PhaseFinale::preparer($tournoi);
        PhaseFinale::publier($tournoi);
    });
    jouerLeTour($tournoi);

    expect(fn () => dansOrganisation($this->organisation, fn () => PhaseFinale::supprimer($tournoi)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Des matchs du tableau final ont été joués');
});

test('choix « barrage » : les meilleurs suivants jouent les places libres, les vainqueurs entrent dans le tableau', function () {
    // 3 poules de 4, 2 qualifiés : 6 directs, tableau de 8, donc 2 barrages entre les 4 meilleurs suivants.
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin, ['choix_repechage' => ChoixRepechage::Barrage], equipes: 12);

    expect(dansOrganisation($this->organisation, fn () => Barrages::necessaires($tournoi)))->toBe(2)
        ->and(fn () => dansOrganisation($this->organisation, fn () => Qualification::calculer($tournoi)))
        ->toThrow(RegleTournoiEnfreinte::class, 'créez d’abord les matchs de barrage');

    $barrages = dansOrganisation($this->organisation, function () use ($tournoi) {
        Barrages::creer($tournoi);

        return Barrages::liste($tournoi);
    });

    expect($barrages->pluck('numero')->all())->toBe(['B1', 'B2'])
        ->and($barrages->every(fn (Rencontre $r) => $r->equipeDomicile->poule_id !== $r->equipeExterieur->poule_id))->toBeTrue()
        ->and($barrages->every(fn (Rencontre $r) => $r->exigeVainqueur()))->toBeTrue();

    $matchDePoule = dansOrganisation($this->organisation, fn () => $tournoi->rencontres()->dePoule()->first());
    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::remettreAVenir($matchDePoule)))
        ->toThrow(RegleTournoiEnfreinte::class, 'La phase finale est commencée');

    dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($barrages[0], 2, 0, true));
    expect(fn () => dansOrganisation($this->organisation, fn () => Qualification::calculer($tournoi)))
        ->toThrow(RegleTournoiEnfreinte::class, '1 barrage sans vainqueur');

    dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($barrages[1], 1, 1, true, 3, 4));
    $repeches = collect(dansOrganisation($this->organisation, fn () => Qualification::calculer($tournoi)))->where('type', 'repeche')->values();

    expect($repeches->pluck('equipe_id')->all())->toBe([$barrages[0]->equipe_domicile_id, $barrages[1]->equipe_exterieur_id])
        ->and($repeches[0]['explication'])->toContain('vainqueur du barrage contre '.$barrages[0]->equipeExterieur->nom);

    dansOrganisation($this->organisation, fn () => PhaseFinale::preparer($tournoi));
    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::remettreAVenir($barrages[0]->fresh())))
        ->toThrow(RegleTournoiEnfreinte::class, 'ce barrage ne peut plus changer');
});

test('la page phase finale propose de créer les barrages', function () {
    $tournoi = tournoiAvecPoulesJouees($this->organisation, $this->admin, ['choix_repechage' => ChoixRepechage::Barrage], equipes: 12);
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(PhaseFinaleDuTournoi::class, ['record' => $tournoi->ulid])
        ->assertActionHidden('preparer')
        ->callAction('creerBarrages')
        ->assertNotified('2 barrages créés : programmez-les dans les matchs.')
        ->assertSee('Barrages')
        ->assertActionVisible('preparer');
});
