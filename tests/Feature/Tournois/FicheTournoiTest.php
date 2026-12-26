<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\EditionsPassees\Pages\GererEditionPassee;
use App\Filament\Organisateur\Resources\EditionsPassees\Pages\ListEditionsPassees;
use App\Models\But;
use App\Models\Carton;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\EditionsPassees;
use App\Support\Tournois\FicheTournoi;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    entrerDansLEspace($this->admin, $this->organisation);
});

test('le modèle fourni s’importe tel quel, avec poules, numéros, buteurs et cartons', function () {
    $analyse = FicheTournoi::analyser(FicheTournoi::modele());
    expect($analyse['erreurs'])->toBe([])->and($analyse['stats'])->toMatchArray(['poules' => 2, 'equipes' => 8, 'joueurs' => 5, 'matchs' => 4, 'sansScore' => 1, 'aCompleter' => 1])
        ->and($analyse['questions'])->toHaveCount(2);

    $edition = FicheTournoi::importer($analyse);
    $finale = $edition->rencontres()->duTableau()->sole();

    expect($edition)->statut->toBe(StatutTournoi::Brouillon)->lieu->toBe('Toumodi')->numero_edition->toBe(8)->qualifies_par_poule->toBe(2)
        ->and($edition->champion->nom)->toBe('Lions')->and($finale->score())->toBe('1 – 1 (tab 4-3)')
        ->and(Joueur::query()->where('nom', 'Yao')->sole()->numero)->toBe(10)
        ->and(But::query()->count())->toBe(4)->and(Carton::query()->count())->toBe(1)
        ->and((int) EditionsPassees::butsAAttribuer($edition)->sum('manque'))->toBe(1);
});

test('une fiche exportée puis réimportée ne change rien et ne double rien', function () {
    $edition = FicheTournoi::importer(FicheTournoi::analyser(FicheTournoi::modele()));
    EditionsPassees::completerButsInconnus($edition);
    $fiche = FicheTournoi::exporter($edition);
    $compter = fn (): array => [Tournoi::query()->count(), Rencontre::query()->count(), Joueur::query()->where('inconnu', false)->count(), $edition->equipes()->count()];
    $avant = $compter();

    expect($fiche)->toContain('Lions 1-1 Tigres (4-3 tab) | 30/08/2025 17:00', "Buts Lions : Koffi Yao 12', Koffi Yao 40' (penalty)", 'Buts Tigres : ?')->not->toContain('Joueur 1');

    FicheTournoi::importer(FicheTournoi::analyser($fiche), $edition);
    expect($compter())->toBe($avant)->and(FicheTournoi::exporter($edition->fresh()))->toBe($fiche);
});

test('les erreurs sont données avec leur ligne et rien n’est enregistré', function () {
    $analyse = FicheTournoi::analyser("=== TOURNOI ===\nNom : Coupe\nDébut : 40/13/2025\n=== MATCHS ===\n[Finale]\nLions 1-0 Aigles\n    Buts Lions : Awa Koné 3', Awa Koné 9'\n    Buts Requins : X");

    expect(array_keys($analyse['erreurs']))->toBe([3, 6, 8])
        ->and(fn () => FicheTournoi::importer($analyse))->toThrow(InvalidArgumentException::class, '3 erreur(s)')
        ->and(Tournoi::query()->count())->toBe(0);
});

test('l’organisateur importe une fiche, et une édition déjà connue n’est pas doublée par erreur', function () {
    Livewire::test(ListEditionsPassees::class)->callAction('importerFiche', ['fiche' => FicheTournoi::modele()])->assertHasNoActionErrors()->assertRedirect();
    Livewire::test(ListEditionsPassees::class)->callAction('importerFiche', ['fiche' => FicheTournoi::modele()])->assertHasActionErrors(['doublon']);
    Livewire::test(ListEditionsPassees::class)->callAction('importerFiche', ['fiche' => FicheTournoi::modele(), 'doublon' => 'completer'])->assertHasNoActionErrors();
    expect(Tournoi::query()->count())->toBe(1);

    Livewire::test(GererEditionPassee::class, ['record' => Tournoi::query()->sole()->getRouteKey()])
        ->callAction('exporterFiche')->assertFileDownloaded();
    Livewire::test(ListEditionsPassees::class)->callAction('consigneIa')->assertFileDownloaded('fiche-tournoi-consigne-ia.txt');
});

test('un tournoi en cours ne peut pas être écrasé par une fiche', function () {
    $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]);
    expect(fn () => FicheTournoi::importer(FicheTournoi::analyser(FicheTournoi::modele()), $tournoi))->toThrow(HttpException::class);
});
