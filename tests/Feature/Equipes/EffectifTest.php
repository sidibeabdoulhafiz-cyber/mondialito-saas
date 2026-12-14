<?php

use App\Enums\PosteJoueur;
use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Filament\Equipe\Resources\Equipes\RelationManagers\JoueursRelationManager as EffectifDuPresident;
use App\Filament\Organisateur\Resources\Equipes\Pages\EditEquipe;
use App\Filament\Organisateur\Resources\Equipes\RelationManagers\JoueursRelationManager as EffectifDeLOrganisation;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Equipes\Effectif;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->president, RoleOrganisation::PresidentEquipe);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_joueurs_equipe' => 3]);
        $this->equipe = Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id, 'president_id' => $this->president->id]);
        $this->autreEquipe = Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id, 'nom' => 'Étoiles du Sud']);
    });
});

/**
 * @param  array<string, mixed>  $donnees
 */
function ajouterJoueur(Equipe $equipe, User $par, array $donnees): Joueur
{
    return dansOrganisation($equipe->organisation, fn () => Effectif::ajouter($par, $equipe, [
        'prenom' => 'Koffi', 'nom' => 'Yao', ...$donnees,
    ]));
}

test('le président ajoute un joueur depuis la fiche de son équipe', function () {
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(EffectifDuPresident::class, ['ownerRecord' => $this->equipe, 'pageClass' => ViewEquipe::class])
        ->callTableAction('ajouter', data: [
            'prenom' => 'Koffi', 'nom' => 'Yao', 'poste' => PosteJoueur::Gardien->value, 'numero' => 1, 'date_naissance' => '2000-05-01',
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Koffi Yao est ajouté à l’effectif.');

    $joueur = Joueur::sole();

    expect($joueur->equipe_id)->toBe($this->equipe->id)
        ->and($joueur->organisation_id)->toBe($this->organisation->id)
        ->and($joueur->poste)->toBe(PosteJoueur::Gardien)
        ->and($joueur->numero)->toBe(1);
});

test('une règle refusée s\'affiche et aucun joueur n\'est ajouté', function () {
    foreach (['Aka', 'Bamba', 'Coulibaly'] as $nom) {
        ajouterJoueur($this->equipe, $this->president, ['nom' => $nom]);
    }

    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(EffectifDuPresident::class, ['ownerRecord' => $this->equipe, 'pageClass' => ViewEquipe::class])
        ->callTableAction('ajouter', data: ['prenom' => 'Didier', 'nom' => 'Drogba'])
        ->assertNotified('Votre équipe a atteint le maximum de 3 joueurs fixé par le tournoi.');

    expect(Joueur::count())->toBe(3);
});

test('l\'effectif respecte les règles du tournoi', function (Closure $preparer, array $donnees, string $message) {
    $preparer($this);

    expect(fn () => ajouterJoueur($this->equipe, $this->president, $donnees))
        ->toThrow(ValidationException::class, $message);
})->with([
    'moins de 7 ans' => [fn () => null, ['date_naissance' => now()->subYears(6)->toDateString()], 'Un joueur doit avoir au moins 7 ans : vérifiez la date de naissance.'],
    'date invraisemblable' => [fn () => null, ['date_naissance' => '1900-01-01'], 'Date de naissance invraisemblable : vérifiez l’année.'],
    'déjà dans l\'effectif' => [fn ($test) => ajouterJoueur($test->equipe, $test->president, ['prenom' => 'Koffi', 'nom' => 'YAO']), [], 'Koffi YAO figure déjà dans l’effectif.'],
    'numéro déjà porté' => [fn ($test) => ajouterJoueur($test->equipe, $test->president, ['nom' => 'Aka', 'numero' => 10]), ['numero' => 10], 'Le numéro 10 est déjà porté par Koffi Aka.'],
    'joueur d\'une équipe en lice' => [fn ($test) => ajouterJoueur($test->autreEquipe, $test->admin, ['prenom' => 'Kôffi']), [], 'Ce joueur est déjà inscrit dans l’équipe « Étoiles du Sud », encore en lice dans ce tournoi.'],
    'équipe refusée' => [fn ($test) => dansOrganisation($test->organisation, fn () => $test->equipe->changerStatut(StatutEquipe::Refusee)), [], 'L’effectif de cette équipe ne peut plus être modifié'],
]);

test('un homonyme né un autre jour est accepté, comme un mercenaire d\'une équipe disqualifiée', function () {
    ajouterJoueur($this->equipe, $this->president, ['date_naissance' => '2000-01-01']);
    ajouterJoueur($this->equipe, $this->president, ['date_naissance' => '2002-02-02']);

    ajouterJoueur($this->autreEquipe, $this->admin, ['prenom' => 'Moussa', 'nom' => 'Traoré']);
    dansOrganisation($this->organisation, fn () => $this->autreEquipe->changerStatut(StatutEquipe::Disqualifiee));
    $mercenaire = ajouterJoueur($this->equipe, $this->president, ['prenom' => 'Moussa', 'nom' => 'Traoré']);

    expect($mercenaire->equipe_id)->toBe($this->equipe->id)
        ->and(dansOrganisation($this->organisation, fn () => $this->equipe->joueurs()->count()))->toBe(3);
});

test('un président ne gère pas l\'effectif d\'une autre équipe', function () {
    expect(fn () => ajouterJoueur($this->autreEquipe, $this->president, []))
        ->toThrow(HttpException::class);
});

test('le président demande le retrait d\'un joueur, l\'organisation l\'accepte', function () {
    $joueur = ajouterJoueur($this->equipe, $this->president, []);

    entrerDansLEspaceEquipe($this->president, $this->organisation);
    Livewire::test(EffectifDuPresident::class, ['ownerRecord' => $this->equipe, 'pageClass' => ViewEquipe::class])
        ->assertTableActionDoesNotExist('retirer')
        ->callTableAction('demanderRetrait', $joueur, ['motif' => 'Il a quitté le quartier.']);

    expect($joueur->fresh()->retrait_motif)->toBe('Il a quitté le quartier.');

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(EffectifDeLOrganisation::class, ['ownerRecord' => $this->equipe, 'pageClass' => EditEquipe::class])
        ->callTableAction('accepterRetrait', $joueur);

    expect(Joueur::count())->toBe(0);
});

test('l\'organisation refuse un retrait en répondant au président', function () {
    $joueur = ajouterJoueur($this->equipe, $this->president, []);
    dansOrganisation($this->organisation, fn () => Effectif::demanderRetrait($this->president, $joueur, 'Blessé pour la saison.'));

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(EffectifDeLOrganisation::class, ['ownerRecord' => $this->equipe, 'pageClass' => EditEquipe::class])
        ->callTableAction('refuserRetrait', $joueur, ['reponse' => 'Il reste licencié jusqu’à la fin du tournoi.']);

    expect($joueur->fresh())
        ->retrait_demande_at->toBeNull()
        ->retrait_reponse->toBe('Il reste licencié jusqu’à la fin du tournoi.');
});

test('un motif de retrait trop court est refusé', function () {
    $joueur = ajouterJoueur($this->equipe, $this->president, []);

    expect(fn () => dansOrganisation($this->organisation, fn () => Effectif::demanderRetrait($this->president, $joueur, 'non')))
        ->toThrow(ValidationException::class, 'Expliquez en quelques mots pourquoi ce joueur doit être retiré.');
});

test('la photo envoyée est réenregistrée en JPEG carré, sans le fichier d\'origine', function () {
    Storage::fake('public');
    $envoi = UploadedFile::fake()->image('photo.png', 900, 600)->store('joueurs/envois', 'public');

    $chemin = Effectif::enregistrerPhoto($envoi);

    Storage::disk('public')->assertMissing($envoi);
    Storage::disk('public')->assertExists($chemin);
    [$largeur, $hauteur, $type] = getimagesizefromstring(Storage::disk('public')->get($chemin));

    expect($chemin)->toStartWith('joueurs/')->toEndWith('.jpg')
        ->and([$largeur, $hauteur, $type])->toBe([480, 480, IMAGETYPE_JPEG]);
});

test('un fichier qui n\'est pas une image est refusé', function () {
    Storage::fake('public');
    Storage::disk('public')->put('joueurs/envois/faux.jpg', '<?php echo "piège"; ?>');

    expect(fn () => Effectif::enregistrerPhoto('joueurs/envois/faux.jpg'))
        ->toThrow(ValidationException::class, 'Cette image est illisible.');

    Storage::disk('public')->assertMissing('joueurs/envois/faux.jpg');
});

test('le président renseigne l\'entraîneur de son équipe', function () {
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(ViewEquipe::class, ['record' => $this->equipe->ulid])
        ->callAction('entraineur', ['entraineur' => 'Hervé Renard']);

    expect($this->equipe->fresh()->entraineur)->toBe('Hervé Renard');
});

test('un gestionnaire de match voit l\'effectif sans le modifier', function () {
    $joueur = ajouterJoueur($this->equipe, $this->president, []);
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);
    entrerDansLEspace($gestionnaire, $this->organisation);

    Livewire::test(EffectifDeLOrganisation::class, ['ownerRecord' => $this->equipe, 'pageClass' => EditEquipe::class])
        ->assertCanSeeTableRecords([$joueur])
        ->assertTableActionHidden('ajouter')
        ->assertTableActionHidden('modifier', $joueur)
        ->assertTableActionHidden('retirer', $joueur);
});
