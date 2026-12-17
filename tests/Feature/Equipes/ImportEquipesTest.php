<?php

use App\Enums\PosteJoueur;
use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Equipes\Pages\ListEquipes;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Equipes\ImportEquipes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 8, 'max_joueurs_equipe' => 2]);
        $this->existante = Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id, 'nom' => 'AS Belleville']);
    });
});

/**
 * @param  list<string>  $lignes
 */
function csvTemporaire(array $lignes): string
{
    $fichier = tempnam(sys_get_temp_dir(), 'import').'.csv';
    file_put_contents($fichier, implode("\n", $lignes));

    return $fichier;
}

test('le modèle Excel se relit, et l\'import crée les équipes et leurs joueurs', function () {
    $import = app(ImportEquipes::class);
    $lignes = $import->lire($import->modele(), 'xlsx');

    expect($lignes)->toHaveCount(2)
        ->and($lignes[2])->toMatchArray(['equipe' => 'AS Exemple', 'prenom' => 'Koffi', 'poste' => 'Gardien']);

    $rapport = dansOrganisation($this->organisation, fn () => $import->importer($this->tournoi, $this->admin, $lignes));

    expect($rapport)->toBe(['equipes' => 1, 'joueurs' => 2, 'erreurs' => []]);

    dansOrganisation($this->organisation, function (): void {
        $equipe = Equipe::query()->where('nom', 'AS Exemple')->sole();
        $gardien = Joueur::query()->where('prenom', 'Koffi')->sole();

        expect($equipe->statut)->toBe(StatutEquipe::Inscrite)
            ->and($equipe->ville)->toBe('Toumodi')
            ->and($gardien->poste)->toBe(PosteJoueur::Gardien)
            ->and($gardien->numero)->toBe(1)
            ->and($gardien->date_naissance->toDateString())->toBe('2004-03-15');
    });
});

test('un CSV d\'Excel (points-virgules) complète l\'équipe existante ; les lignes refusées sont signalées', function () {
    $fichier = csvTemporaire([
        'Équipe;Prénom;Nom;Poste;N°;Né le',
        'as belleville;Jean;Kouassi;milieu;10;01/02/2001',
        'AS Belleville;Paul;Kouamé;;11;',
        'AS Belleville;Marc;Yao;;12;',          // au-delà du plafond de 2 joueurs
        'Lions;Ali;Traoré;;3;31/02/2001',       // date impossible
        ';Sans;Équipe;;;',
    ]);
    $import = app(ImportEquipes::class);

    $rapport = dansOrganisation($this->organisation, fn () => $import->importer($this->tournoi, $this->admin, $import->lire($fichier, 'csv'), inscrire: false));

    expect($rapport['equipes'])->toBe(1)
        ->and($rapport['joueurs'])->toBe(2)
        ->and($rapport['erreurs'])->toHaveCount(3)
        ->and($rapport['erreurs'][0])->toStartWith('Ligne 4 :')
        ->and($rapport['erreurs'][1])->toContain('31/02/2001')
        ->and($rapport['erreurs'][2])->toBe('Ligne 6 : nom de l’équipe manquant.');

    dansOrganisation($this->organisation, function (): void {
        expect($this->existante->joueurs()->count())->toBe(2)
            ->and(Joueur::query()->where('prenom', 'Jean')->sole()->poste)->toBe(PosteJoueur::MilieuDefensif)
            ->and(Equipe::query()->where('nom', 'Lions')->sole()->statut)->toBe(StatutEquipe::EnAttente);
    });
});

test('un fichier sans colonne Équipe est refusé', function () {
    expect(fn () => app(ImportEquipes::class)->lire(csvTemporaire(['Nom,Prénom', 'Yao,Koffi']), 'csv'))
        ->toThrow(ValidationException::class, 'La colonne « Équipe » est introuvable');
});

test('depuis la liste des équipes, l\'administrateur importe un fichier', function () {
    Storage::fake('local');
    entrerDansLEspace($this->admin, $this->organisation);
    $fichier = UploadedFile::fake()->createWithContent('equipes.csv', "Équipe,Prénom,Nom\nAS Commerce,Awa,Konan\n");

    Livewire::test(ListEquipes::class)
        ->callAction('importer', data: ['tournoi' => $this->tournoi->id, 'fichier' => $fichier, 'inscrire' => true])
        ->assertHasNoActionErrors()
        ->assertNotified('1 équipe créée, 1 joueur ajouté.');

    expect(dansOrganisation($this->organisation, fn () => Equipe::query()->where('nom', 'AS Commerce')->sole()->joueurs()->count()))->toBe(1);
});
