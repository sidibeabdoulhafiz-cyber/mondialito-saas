<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\EditionsPassees\Pages\GererEditionPassee;
use App\Filament\Organisateur\Resources\EditionsPassees\Pages\ListEditionsPassees;
use App\Filament\Organisateur\Resources\EditionsPassees\RelationManagers\MatchsRelationManager;
use App\Filament\Organisateur\Resources\Tournois\Pages\ListTournois;
use App\Models\But;
use App\Models\Distinction;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\EditionsPassees;
use App\Support\Tournois\FeuilleDeMatch;
use Livewire\Livewire;

const SAISIE = <<<'TXT'
[Poule A]
Lions 2-1 Aigles | 12/05/2025 16:00
Lions 1-0 Buffles
Aigles 0-0 Buffles
[Poule B]
Éléphants 3-0 Panthères
Éléphants 1-1 Gazelles
Panthères vs Gazelles
[Finale]
Lions 1-1 Éléphants (4-3 tab) | 20/05/2025
[3e place]
Aigles 2-0 Gazelles
TXT;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');
    entrerDansLEspace($this->admin, $this->organisation);
});

function edition(): Tournoi
{
    return Tournoi::query()->where('est_archive', true)->sole();
}

test('l\'organisateur reconstitue une édition par la saisie rapide, à part des tournois en cours', function () {
    Livewire::test(ListEditionsPassees::class)
        ->callAction('nouveau', ['numero_edition' => 9, 'nom' => 'Mondialito 2025', 'date_debut' => '2025-05-01', 'date_fin' => '2025-05-31', 'format' => 'poules'])
        ->assertHasNoActionErrors();

    $tournoi = edition();
    expect($tournoi->statut)->toBe(StatutTournoi::Brouillon);

    Livewire::test(GererEditionPassee::class, ['record' => $tournoi->getRouteKey()])
        ->callAction('saisieRapide', ['texte' => SAISIE])
        ->assertNotified('8 match(s) enregistré(s), 6 équipe(s) créée(s).');

    $tournoi->refresh();
    expect($tournoi->poules()->count())->toBe(2)
        ->and($tournoi->rencontres()->where('statut', 'termine')->count())->toBe(7)
        ->and($tournoi->champion?->nom)->toBe('Lions')
        ->and($tournoi->date_debut->toDateString())->toBe('2025-05-12')
        ->and($tournoi->date_fin->toDateString())->toBe('2025-05-20');

    // Ressaisir un match le met à jour, sans doublon.
    EditionsPassees::importer($tournoi, "[Poule B]\nPanthères 1-2 Gazelles");
    expect($tournoi->rencontres()->count())->toBe(8);

    Livewire::test(ListTournois::class)->assertCanNotSeeTableRecords([$tournoi]);
    $this->get($this->site.'/tournois/'.$tournoi->slug)->assertNotFound();
});

test('les buteurs d\'un match sont saisis, jamais plus que le score', function () {
    $tournoi = EditionsPassees::creer(['nom' => 'Mondialito 2025', 'date_debut' => '2025-05-01']);
    EditionsPassees::importer($tournoi, SAISIE);
    $match = $tournoi->rencontres()->whereHas('equipeExterieur', fn ($query) => $query->where('nom', 'Aigles'))->where('phase', 'groupes')->sole();

    Livewire::test(MatchsRelationManager::class, ['ownerRecord' => $tournoi, 'pageClass' => GererEditionPassee::class])
        ->callTableAction('evenements', $match, ['buts' => [
            ['equipe_id' => $match->equipe_domicile_id, 'joueur' => 'Koffi Yao', 'minute' => 10, 'type' => 'normal'],
            ['equipe_id' => $match->equipe_domicile_id, 'joueur' => 'Koffi Yao', 'minute' => 50, 'type' => 'penalty'],
            ['equipe_id' => $match->equipe_exterieur_id, 'joueur' => 'Ali Bamba', 'minute' => 70, 'type' => 'normal'],
        ], 'cartons' => []])
        ->assertNotified('Buteurs enregistrés.');

    expect(But::query()->where('rencontre_id', $match->id)->count())->toBe(3)
        ->and(Joueur::query()->where('nom', 'Yao')->sole()->sportif_id)->not->toBeNull();

    expect(fn () => EditionsPassees::evenements($match, array_fill(0, 3, ['equipe_id' => $match->equipe_domicile_id, 'joueur' => 'Koffi Yao'])))
        ->toThrow(InvalidArgumentException::class, 'Lions : 3 buteur(s) pour 2 but(s)');
});

test('publier suffit : l\'édition est sur le site avec son palmarès validé, le buteur inconnu n\'est jamais classé', function () {
    $tournoi = EditionsPassees::creer(['nom' => 'Mondialito 2025', 'date_debut' => '2025-05-01']);
    EditionsPassees::importer($tournoi, SAISIE);
    $match = $tournoi->rencontres()->whereHas('equipeExterieur', fn ($query) => $query->where('nom', 'Panthères'))->where('statut', 'termine')->sole();
    EditionsPassees::evenements($match, [['equipe_id' => $match->equipe_domicile_id, 'joueur' => 'Didier Kouamé', 'type' => 'normal']]);

    expect(fn () => EditionsPassees::publier($tournoi, $this->admin))->toThrow(InvalidArgumentException::class);

    Livewire::test(GererEditionPassee::class, ['record' => $tournoi->getRouteKey()])
        ->callAction('publier', ['buteurs' => 'inconnu'])
        ->assertNotified('Édition publiée.');

    $tournoi->refresh();
    expect($tournoi->statut)->toBe(StatutTournoi::Termine)
        ->and(EditionsPassees::butsAAttribuer($tournoi))->toBeEmpty()
        ->and(Distinction::query()->where('tournoi_id', $tournoi->id)->where('statut', 'validee')->pluck('type')->sort()->values()->all())
        ->toBe(['champion', 'finaliste', 'meilleur_buteur', 'troisieme'])
        ->and(FeuilleDeMatch::meilleursButeurs($tournoi)->pluck('joueur.nom')->all())->toBe(['Kouamé']);

    $this->get($this->site.'/tournois/'.$tournoi->slug)->assertOk()->assertSee('Lions')->assertSee('Didier Kouamé');

    // Republier recalcule le palmarès sans doublon.
    EditionsPassees::publier($tournoi->fresh(), $this->admin);
    expect(Distinction::query()->where('tournoi_id', $tournoi->id)->where('type', 'champion')->count())->toBe(1);
});

test('une édition passée se supprime avec tout son contenu', function () {
    $tournoi = EditionsPassees::creer(['nom' => 'Mondialito 2025', 'date_debut' => '2025-05-01']);
    EditionsPassees::importer($tournoi, SAISIE);

    Livewire::test(GererEditionPassee::class, ['record' => $tournoi->getRouteKey()])
        ->callAction('supprimerEdition', ['confirmation' => 'SUPPRIMER'])
        ->assertHasNoActionErrors();

    expect(Tournoi::query()->where('est_archive', true)->exists())->toBeFalse()
        ->and(Equipe::query()->count())->toBe(0);
});
