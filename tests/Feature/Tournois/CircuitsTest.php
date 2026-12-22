<?php

use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Circuits\Pages\ManageCircuits;
use App\Models\Circuit;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\ClassementCircuit;
use App\Support\Tournois\EditionsPassees;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin)->create(['slug' => 'toumodi']);
    entrerDansLEspace($this->admin, $this->organisation);
});

/**
 * Tournoi terminé : demi-finales et finale. Le premier nom gagne, puis finaliste, puis les deux demi-finalistes.
 *
 * @param  list<string>  $equipes
 */
function tournoiTermine(array $equipes): Tournoi
{
    $tournoi = Tournoi::factory()->eliminationDirecte(4)->create();
    $inscrites = collect($equipes)->map(fn (string $nom): Equipe => EditionsPassees::equipe($tournoi, $nom));
    [$a, $b, $c, $d] = $inscrites->all();

    foreach ([[1, 1, $a, $c, 2, 0], [1, 2, $b, $d, 1, 0], [2, 1, $a, $b, 3, 1]] as [$tour, $ordre, $domicile, $exterieur, $x, $y]) {
        $match = $tournoi->rencontres()->make();
        $match->forceFill(['organisation_id' => $tournoi->organisation_id, 'phase' => 'tableau', 'tour' => $tour, 'ordre' => $ordre, 'numero' => 'F'.$tour.$ordre, 'equipe_domicile_id' => $domicile->id,
            'equipe_exterieur_id' => $exterieur->id, 'score_domicile' => $x, 'score_exterieur' => $y, 'statut' => 'termine', 'est_publie' => true])->save();
    }

    $tournoi->forceFill(['statut' => StatutTournoi::Termine, 'champion_id' => $a->id])->save();

    return $tournoi;
}

test('le classement additionne les meilleures places des tournois terminés', function () {
    Livewire::test(ManageCircuits::class)->callAction('create', [
        'nom' => 'Circuit du Bélier', 'est_publie' => true, 'bareme' => Circuit::BAREME_PAR_DEFAUT,
        'tournois' => [tournoiTermine(['Lions', 'Aigles', 'Buffles', 'Requins'])->id, tournoiTermine(['Aigles', 'Lions', 'Panthères', 'Requins'])->id,
            Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert])->id],
    ])->assertHasNoActionErrors();
    $classement = ClassementCircuit::de(Circuit::query()->sole())->keyBy('nom');

    expect($classement['Lions'])->toMatchArray(['rang' => 1, 'points' => 17, 'titres' => 1, 'tournois' => 2])
        ->and($classement['Aigles'])->toMatchArray(['rang' => 1, 'points' => 17])
        ->and($classement['Requins'])->toMatchArray(['rang' => 3, 'points' => 8, 'tournois' => 2])
        ->and($classement['Buffles']['points'])->toBe(4);

    $this->get('http://toumodi.localhost/circuits/circuit-du-belier')->assertOk()->assertSee('Lions');
    $this->get('http://toumodi.localhost/')->assertSee('Circuit du Bélier');
});

test('un circuit non publié ou d\'une autre organisation est introuvable, et ne prend pas les tournois des autres', function () {
    $autre = Organisation::factory()->create(['slug' => 'bouake']);
    $tournoiAutre = dansOrganisation($autre, fn () => Tournoi::factory()->create());
    dansOrganisation($autre, fn () => Circuit::query()->create(['nom' => 'Autre', 'bareme' => [], 'est_publie' => true]));
    Circuit::query()->create(['nom' => 'Brouillon', 'bareme' => []]);

    Livewire::test(ManageCircuits::class)->callAction('create', ['nom' => 'Pirate', 'bareme' => Circuit::BAREME_PAR_DEFAUT, 'tournois' => [$tournoiAutre->id]]);
    expect(Circuit::query()->where('nom', 'Pirate')->first()?->tournois()->count() ?? 0)->toBe(0);

    $this->get('http://toumodi.localhost/circuits/brouillon')->assertNotFound();
    $this->get('http://toumodi.localhost/circuits/autre')->assertNotFound();
});
