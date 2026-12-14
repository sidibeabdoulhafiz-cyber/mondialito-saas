<?php

use App\Enums\FormatTournoi;
use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Tournois\Pages\PoulesDuTournoi;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Poule;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\Poules;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Collection;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create(['name' => 'Awa Diallo']);
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 8, 'equipes_par_poule' => 4]);
        $this->equipes = Equipe::factory()->inscrite()->count(8)->create(['tournoi_id' => $this->tournoi->id]);
    });
});

function poulesDe(Tournoi $tournoi): Collection
{
    return dansOrganisation($tournoi->organisation, fn () => $tournoi->poules()->with('equipes')->get());
}

test('l\'organisation crée les poules conseillées, nommées A, B…', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(PoulesDuTournoi::class, ['record' => $this->tournoi->ulid])
        ->assertSee('2 sont conseillées')
        ->callAction('creerPoules', ['nombre' => 2])
        ->assertNotified('Poules créées.')
        ->assertSee('Poule A')
        ->assertSee('Poule B');

    expect(poulesDe($this->tournoi)->pluck('nom')->all())->toBe(['Poule A', 'Poule B']);
});

test('le tirage répartit toutes les équipes inscrites à tour de rôle et garde sa trace', function () {
    $enAttente = dansOrganisation($this->organisation, fn () => Equipe::factory()->create(['tournoi_id' => $this->tournoi->id]));
    dansOrganisation($this->organisation, fn () => Poules::creer($this->tournoi, 2));
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(PoulesDuTournoi::class, ['record' => $this->tournoi->ulid])
        ->callAction('tirage')
        ->assertNotified('Tirage au sort fait.')
        ->assertSee('par Awa Diallo');

    $poules = poulesDe($this->tournoi);
    $trace = $this->tournoi->fresh()->tirage_poules;

    expect($poules->map(fn (Poule $poule) => $poule->equipes->count())->all())->toBe([4, 4])
        ->and($enAttente->fresh()->poule_id)->toBeNull()
        ->and($trace['par'])->toBe('Awa Diallo')
        ->and($trace['ordre'])->toHaveCount(8)
        ->and(collect($trace['ordre'])->pluck('poule')->take(4)->all())->toBe(['Poule A', 'Poule B', 'Poule A', 'Poule B']);
});

test('le tirage est refusé quand les poules débordent', function () {
    dansOrganisation($this->organisation, fn () => Poules::creer($this->tournoi, 1));

    expect(fn () => dansOrganisation($this->organisation, fn () => Poules::tirer($this->tournoi, $this->admin)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Avec 1 poule, certaines auraient 8 équipes, plus que les 4 prévues : créez une poule de plus.');
});

test('le mélange donne à chaque ordre sa chance', function () {
    $premiers = collect(range(1, 400))->map(fn () => Poules::melanger([1, 2, 3, 4])[0])->countBy();

    expect($premiers->keys()->sort()->values()->all())->toBe([1, 2, 3, 4])
        ->and($premiers->min())->toBeGreaterThan(60);
});

test('placement à la main, retrait et poule complète', function () {
    [$a] = dansOrganisation($this->organisation, fn () => Poules::creer($this->tournoi, 2)->all());
    entrerDansLEspace($this->admin, $this->organisation);
    $page = Livewire::test(PoulesDuTournoi::class, ['record' => $this->tournoi->ulid]);

    foreach ($this->equipes->take(4) as $equipe) {
        $page->callAction(TestAction::make('placer'.$a->id)->schemaComponent('poule'.$a->id, 'content'), ['equipe' => $equipe->id]);
    }

    expect(fn () => dansOrganisation($this->organisation, fn () => Poules::placer($this->equipes[4], $a->fresh())))
        ->toThrow(RegleTournoiEnfreinte::class, 'La Poule A est complète : 4 équipes au maximum.');

    $page->callAction(TestAction::make('retirer'.$this->equipes[0]->id)->schemaComponent('poule'.$a->id.'.equipe'.$this->equipes[0]->id, 'content'))
        ->assertNotified($this->equipes[0]->nom.' n’est plus dans la Poule A.');

    expect(poulesDe($this->tournoi)->first()->equipes)->toHaveCount(3);
});

test('une équipe refusée quitte sa poule', function () {
    dansOrganisation($this->organisation, function (): void {
        Poules::creer($this->tournoi, 2);
        Poules::tirer($this->tournoi, $this->admin);
        $this->equipes[0]->refresh()->changerStatut(StatutEquipe::EnAttente);
    });

    expect($this->equipes[0]->fresh()->poule_id)->toBeNull();
});

test('supprimer une poule et vider les poules', function () {
    dansOrganisation($this->organisation, function (): void {
        [$a] = Poules::creer($this->tournoi, 2)->all();
        Poules::tirer($this->tournoi, $this->admin);
        Poules::supprimer($a);

        expect(Poules::equipesNonPlacees($this->tournoi))->toHaveCount(4);

        Poules::vider($this->tournoi);

        expect($this->tournoi->fresh()->tirageFait())->toBeFalse()
            ->and($this->tournoi->fresh()->tirage_poules)->toBeNull()
            ->and($this->tournoi->poules()->count())->toBe(1);
    });
});

test('les poules sont figées hors des inscriptions et du tournoi en cours', function (array $attributs, string $message) {
    dansOrganisation($this->organisation, fn () => $this->tournoi->forceFill($attributs)->saveQuietly());

    expect(fn () => dansOrganisation($this->organisation, fn () => Poules::creer($this->tournoi->fresh(), 1)))
        ->toThrow(RegleTournoiEnfreinte::class, $message);
})->with([
    'brouillon' => [['statut' => StatutTournoi::Brouillon], 'Ouvrez d’abord les inscriptions'],
    'terminé' => [['statut' => StatutTournoi::Termine], 'Le tournoi est terminé : les poules ne changent plus.'],
    'sans poules' => [['format' => FormatTournoi::EliminationDirecte], 'Ce tournoi se joue sans poules.'],
]);

test('un contrôleur voit les poules sans pouvoir les modifier', function () {
    dansOrganisation($this->organisation, fn () => Poules::creer($this->tournoi, 2));
    $controleur = User::factory()->create();
    $this->organisation->ajouterMembre($controleur, RoleOrganisation::Controleur);
    entrerDansLEspace($controleur, $this->organisation);

    Livewire::test(PoulesDuTournoi::class, ['record' => $this->tournoi->ulid])
        ->assertSee('Poule A')
        ->assertActionHidden('tirage')
        ->assertActionHidden('creerPoules');
});

test('le site public montre les poules une fois le tirage fait', function () {
    dansOrganisation($this->organisation, fn () => Poules::creer($this->tournoi, 2));
    $adresse = 'http://'.$this->organisation->slug.'.'.config('app.domaine').'/tournois/'.$this->tournoi->slug;

    $this->get($adresse)->assertOk()->assertDontSee('Poule A');

    dansOrganisation($this->organisation, fn () => Poules::tirer($this->tournoi, $this->admin));

    $this->get($adresse)->assertOk()->assertSee('Poule A')->assertSee($this->equipes[0]->nom);
});
