<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\Pages\ListRencontres;
use App\Filament\Organisateur\Resources\Tournois\Pages\PoulesDuTournoi;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\Classement;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 8, 'equipes_par_poule' => 4]);
        $this->equipes = Equipe::factory()->inscrite()->count(8)->create(['tournoi_id' => $this->tournoi->id]);
        Poules::creer($this->tournoi, 2);
        Poules::tirer($this->tournoi, $this->admin);
    });
});

/**
 * Lance le tournoi et joue un match de la poule A entre deux équipes données (dans cet ordre).
 */
function jouer(Tournoi $tournoi, Equipe $a, Equipe $b, int $butsA, int $butsB): void
{
    dansOrganisation($tournoi->organisation, function () use ($tournoi, $a, $b, $butsA, $butsB): void {
        $rencontre = $tournoi->rencontres()
            ->where(fn ($q) => $q->where(['equipe_domicile_id' => $a->id, 'equipe_exterieur_id' => $b->id])
                ->orWhere(fn ($q) => $q->where(['equipe_domicile_id' => $b->id, 'equipe_exterieur_id' => $a->id])))
            ->sole();
        $domicileEstA = $rencontre->equipe_domicile_id === $a->id;
        Resultats::enregistrerScore($rencontre, $domicileEstA ? $butsA : $butsB, $domicileEstA ? $butsB : $butsA, true);
    });
}

function pouleA(Tournoi $tournoi): Poule
{
    return dansOrganisation($tournoi->organisation, fn () => $tournoi->poules()->with('equipes')->first());
}

test('chaque équipe rencontre une fois chacune des autres de sa poule, journée par journée', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(PoulesDuTournoi::class, ['record' => $this->tournoi->ulid])
        ->callAction('genererMatchs')
        ->assertNotified('12 matchs de poule créés : programmez-les dans « Matchs ».');

    $rencontres = dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()->get());

    expect($rencontres)->toHaveCount(12)
        ->and($rencontres->pluck('numero')->first())->toBe('M01')
        ->and($rencontres->pluck('journee')->unique()->sort()->values()->all())->toBe([1, 2, 3]);

    // Une équipe ne joue qu'une fois par journée, et rencontre chacune des trois autres.
    foreach ($this->equipes as $equipe) {
        $siens = $rencontres->filter(fn (Rencontre $r) => in_array($equipe->id, [$r->equipe_domicile_id, $r->equipe_exterieur_id], true));
        expect($siens)->toHaveCount(3)
            ->and($siens->pluck('journee')->unique())->toHaveCount(3);
    }
});

test('avec une poule impaire, une équipe se repose à chaque journée', function () {
    $journees = MatchsDePoule::tourniquet(['A', 'B', 'C', 'D', 'E']);

    expect($journees)->toHaveCount(5)
        ->and(collect($journees)->flatten(1))->toHaveCount(10)
        ->and(collect($journees)->every(fn (array $duels) => count($duels) === 2))->toBeTrue();
});

test('les poules sont figées une fois les matchs créés, et les matchs une fois joués', function () {
    dansOrganisation($this->organisation, fn () => MatchsDePoule::generer($this->tournoi));

    expect(fn () => dansOrganisation($this->organisation, fn () => Poules::tirer($this->tournoi, $this->admin)))
        ->toThrow(RegleTournoiEnfreinte::class, 'supprimez d’abord ces matchs');

    dansOrganisation($this->organisation, fn () => $this->tournoi->changerStatut(StatutTournoi::EnCours));
    $poule = pouleA($this->tournoi);
    jouer($this->tournoi, $poule->equipes[0], $poule->equipes[1], 1, 0);

    expect(fn () => dansOrganisation($this->organisation, fn () => MatchsDePoule::supprimer($this->tournoi)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Des matchs de poule ont déjà été joués');
});

test('un résultat ne se saisit que pendant le tournoi', function () {
    dansOrganisation($this->organisation, fn () => MatchsDePoule::generer($this->tournoi));
    $rencontre = dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()->first());

    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($rencontre, 1, 0, true)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Démarrez d’abord le tournoi');
});

test('le classement compte les points puis les critères, et explique chaque place', function () {
    dansOrganisation($this->organisation, function (): void {
        MatchsDePoule::generer($this->tournoi);
        $this->tournoi->changerStatut(StatutTournoi::EnCours);
    });
    [$a, $b, $c, $d] = pouleA($this->tournoi)->equipes->all();

    jouer($this->tournoi, $a, $b, 3, 0);
    jouer($this->tournoi, $c, $d, 1, 0);
    jouer($this->tournoi, $a, $c, 1, 1);
    jouer($this->tournoi, $b, $d, 2, 2);

    $classement = dansOrganisation($this->organisation, fn () => Classement::dePoule(pouleA($this->tournoi)));

    expect(collect($classement)->map(fn ($l) => [$l['equipe']->id, $l['points'], $l['joues']])->all())->toBe([
        [$a->id, 4, 2], [$c->id, 4, 2], [$d->id, 1, 2], [$b->id, 1, 2],
    ])
        ->and($classement[0]['explication'])->toBe('Devant '.$c->nom.' : meilleure différence de buts (+3 contre +1)')
        ->and($classement[1]['explication'])->toBe('Devant '.$d->nom.' : plus de points (4 contre 1)')
        ->and($classement[2]['explication'])->toBe('Devant '.$b->nom.' : meilleure différence de buts (-1 contre -3)');
});

test('la confrontation directe départage deux équipes à égalité de points', function () {
    dansOrganisation($this->organisation, function (): void {
        $this->tournoi->forceFill(['criteres' => ['confrontation_directe', 'tirage_au_sort']])->saveQuietly();
        MatchsDePoule::generer($this->tournoi);
        $this->tournoi->changerStatut(StatutTournoi::EnCours);
    });
    [$a, $b, $c, $d] = pouleA($this->tournoi)->equipes->all();

    jouer($this->tournoi, $b, $a, 1, 0);   // B bat A
    jouer($this->tournoi, $a, $c, 5, 0);   // A : 3 pts, +4 ; B : 3 pts, +1
    jouer($this->tournoi, $c, $d, 0, 0);

    $classement = dansOrganisation($this->organisation, fn () => Classement::dePoule(pouleA($this->tournoi)));

    expect($classement[0]['equipe']->id)->toBe($b->id)
        ->and($classement[0]['explication'])->toBe('Devant '.$a->nom.' : confrontation directe');

    // C et D : un nul entre elles, même tout : le tirage au sort tranche, une fois pour toutes.
    $ordre = $this->tournoi->fresh()->ordre_tirage;
    $encore = dansOrganisation($this->organisation, fn () => Classement::dePoule(pouleA($this->tournoi)));

    expect($classement[2]['explication'])->toStartWith('Devant ')->toContain('tirage au sort (n° ')
        ->and($this->tournoi->fresh()->ordre_tirage)->toBe($ordre)
        ->and($encore[2]['equipe']->id)->toBe($classement[2]['equipe']->id);
});

test('forfait et double forfait', function () {
    dansOrganisation($this->organisation, function (): void {
        $this->tournoi->forceFill(['score_forfait' => 3])->saveQuietly();
        MatchsDePoule::generer($this->tournoi);
        $this->tournoi->changerStatut(StatutTournoi::EnCours);
    });
    [$a, $b, $c, $d] = pouleA($this->tournoi)->equipes->all();
    $match = fn (Equipe $x, Equipe $y) => dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()
        ->whereIn('equipe_domicile_id', [$x->id, $y->id])->whereIn('equipe_exterieur_id', [$x->id, $y->id])->sole());

    $ab = $match($a, $b);
    dansOrganisation($this->organisation, fn () => Resultats::declarerForfait($ab, $ab->equipe_domicile_id === $a->id ? 'domicile' : 'exterieur'));
    dansOrganisation($this->organisation, fn () => Resultats::declarerForfait($match($c, $d), 'double'));

    $points = collect(dansOrganisation($this->organisation, fn () => Classement::dePoule(pouleA($this->tournoi))))
        ->mapWithKeys(fn ($l) => [$l['equipe']->id => $l['points']]);

    expect(dansOrganisation($this->organisation, fn () => $ab->fresh()->texteForfait()))->toBe('Forfait de '.$a->nom)
        ->and($ab->fresh()->vainqueurId())->toBe($b->id)
        ->and($points[$b->id])->toBe(3)
        ->and($points[$a->id])->toBe(0)
        ->and($points[$c->id])->toBe(0)
        ->and($points[$d->id])->toBe(0);
});

test('le gestionnaire de match saisit un score depuis la liste des matchs', function () {
    dansOrganisation($this->organisation, function (): void {
        MatchsDePoule::generer($this->tournoi);
        $this->tournoi->changerStatut(StatutTournoi::EnCours);
    });
    $rencontre = dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()->first());
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);
    entrerDansLEspace($gestionnaire, $this->organisation);

    Livewire::test(ListRencontres::class)
        ->callTableAction('programmer', $rencontre, ['date_heure' => '2027-02-06 15:00', 'terrain' => 'Stade municipal'])
        ->callTableAction('score', $rencontre, ['domicile' => 2, 'exterieur' => 1])
        ->assertNotified($rencontre->affiche().' : 2 – 1 (fin du match)');

    expect($rencontre->fresh())
        ->statut->toBe(StatutRencontre::Termine)
        ->score()->toBe('2 – 1')
        ->terrain->toBe('Stade municipal');
});

test('un contrôleur voit les matchs sans les modifier', function () {
    dansOrganisation($this->organisation, fn () => MatchsDePoule::generer($this->tournoi));
    $rencontre = dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()->first());
    $controleur = User::factory()->create();
    $this->organisation->ajouterMembre($controleur, RoleOrganisation::Controleur);
    entrerDansLEspace($controleur, $this->organisation);

    Livewire::test(ListRencontres::class)
        ->assertCanSeeTableRecords([$rencontre])
        ->assertTableActionHidden('score', $rencontre)
        ->assertTableActionHidden('programmer', $rencontre);
});

test('une équipe qui a des matchs ne peut plus être refusée, seulement disqualifiée', function () {
    dansOrganisation($this->organisation, fn () => MatchsDePoule::generer($this->tournoi));
    $equipe = $this->equipes[0]->fresh();

    expect(fn () => dansOrganisation($this->organisation, fn () => $equipe->changerStatut(StatutEquipe::Refusee)))
        ->toThrow(RegleTournoiEnfreinte::class, 'disqualifiez-la');

    dansOrganisation($this->organisation, fn () => $equipe->changerStatut(StatutEquipe::Disqualifiee));

    expect($equipe->fresh()->poule_id)->not->toBeNull();
});

test('le site public montre le classement et les matchs', function () {
    dansOrganisation($this->organisation, function (): void {
        MatchsDePoule::generer($this->tournoi);
        $this->tournoi->changerStatut(StatutTournoi::EnCours);
    });
    [$a, $b] = pouleA($this->tournoi)->equipes->all();
    jouer($this->tournoi, $a, $b, 2, 0);

    $this->get('http://'.$this->organisation->slug.'.'.config('app.domaine').'/tournois/'.$this->tournoi->slug)
        ->assertOk()
        ->assertSee('Journée 1')
        ->assertSee('<th scope="col"><abbr title="Points">Pts</abbr></th>', false)
        ->assertSee('Devant ', false);
});
