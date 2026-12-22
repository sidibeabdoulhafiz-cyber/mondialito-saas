<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Filament\Organisateur\Resources\Distinctions\Pages\ManageDistinctions;
use App\Models\But;
use App\Models\Distinction;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\Palmares;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Termine]);
        [$this->a, $this->b, $this->c, $this->d] = Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $this->tournoi->id])->all();

        $match = function (Equipe $domicile, Equipe $exterieur, int $tour, bool $petite, array $score): Rencontre {
            $rencontre = Rencontre::factory()->create(['tournoi_id' => $this->tournoi->id, 'equipe_domicile_id' => $domicile->id, 'equipe_exterieur_id' => $exterieur->id]);
            $rencontre->forceFill(['phase' => Rencontre::PHASE_TABLEAU, 'tour' => $tour, 'est_petite_finale' => $petite, 'statut' => StatutRencontre::Termine,
                'score_domicile' => $score[0], 'score_exterieur' => $score[1], 'est_publie' => true])->saveQuietly();

            return $rencontre;
        };

        $finale = $match($this->a, $this->b, 2, false, [1, 2]);
        $match($this->c, $this->d, 2, true, [3, 0]);

        $this->buteur = Joueur::factory()->create(['equipe_id' => $this->b->id]);
        $autre = Joueur::factory()->create(['equipe_id' => $this->a->id]);
        But::factory()->count(2)->create(['rencontre_id' => $finale->id, 'joueur_id' => $this->buteur->id]);
        But::factory()->create(['rencontre_id' => $finale->id, 'joueur_id' => $autre->id]);
        But::factory()->count(3)->create(['rencontre_id' => $finale->id, 'joueur_id' => $autre->id, 'type' => TypeBut::ContreSonCamp]);
    });
});

test('le palmarès se propose depuis la finale, la petite finale et les buteurs, sans doublon', function () {
    dansOrganisation($this->organisation, function (): void {
        expect(Palmares::proposer($this->tournoi))->toBe(4)
            ->and(Palmares::proposer($this->tournoi))->toBe(0);

        $types = Distinction::query()->orderBy('ordre')->get()->mapWithKeys(fn (Distinction $d): array => [$d->type => $d->joueur_id ?? $d->equipe_id]);

        expect($types->all())->toBe([
            'champion' => $this->b->id, 'finaliste' => $this->a->id, 'troisieme' => $this->c->id, 'meilleur_buteur' => $this->buteur->id,
        ])->and(Distinction::query()->firstWhere('type', 'meilleur_buteur')->valeur)->toBe('2 buts');
    });
});

test('seules les distinctions validées par l\'organisation paraissent sur l\'espace public', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageDistinctions::class)->callAction('proposer', data: ['tournoi' => $this->tournoi->id]);

    $url = 'http://toumodi.'.config('app.domaine').'/tournois/'.$this->tournoi->slug;
    $this->get($url)->assertOk()->assertDontSee('<h2>Palmarès</h2>', false);

    $champion = dansOrganisation($this->organisation, fn () => Distinction::query()->firstWhere('type', 'champion'));
    Livewire::test(ManageDistinctions::class)->callTableAction('valider', $champion);

    $this->get($url)->assertOk()->assertSee('Palmarès')->assertSee('Champion')->assertSee($this->b->nom)->assertDontSee('Finaliste');
});

test('un contrôleur voit le palmarès sans le modifier', function () {
    $controleur = User::factory()->create();
    $this->organisation->ajouterMembre($controleur, RoleOrganisation::Controleur);
    dansOrganisation($this->organisation, fn () => Palmares::proposer($this->tournoi));
    entrerDansLEspace($controleur, $this->organisation);

    $champion = dansOrganisation($this->organisation, fn () => Distinction::query()->firstWhere('type', 'champion'));
    Livewire::test(ManageDistinctions::class)->assertActionHidden('proposer')->assertTableActionHidden('valider', $champion);
    expect(fn () => Palmares::valider($champion, $controleur))->toThrow(HttpException::class);
});
