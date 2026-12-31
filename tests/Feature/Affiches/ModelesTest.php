<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeAffiche;
use App\Filament\Organisateur\Resources\Affiches\Pages\ManageAffiches;
use App\Filament\Organisateur\Resources\Affiches\Pages\ModelesDAffiches;
use App\Models\Affiche;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\Joueur;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Affiches\Contenu;
use App\Support\Affiches\Dessin;
use App\Support\Affiches\Studio;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'couleur' => '#0C2AA8']);
    $this->forfait = function (string $slug): void {
        $this->organisation->forceFill(['forfait_id' => Forfait::query()->where('slug', $slug)->value('id')])->save();
        $this->organisation->refresh();
    };
    ($this->forfait)('gratuit');
    $this->tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);

        return $tournoi;
    });
    $this->jouer = fn (int $journee) => $this->tournoi->rencontres()->where('journee', $journee)->get()
        ->each(fn ($match) => $match->forceFill(['score_domicile' => 2, 'score_exterieur' => 1, 'statut' => StatutRencontre::Termine])->save());
});

test('chaque affiche a trois modèles en Gratuit et cinq en Pro, tous avec un exemple', function (TypeAffiche $type) {
    expect(ModeleAffiche::ouverts($this->organisation, $type)->pluck('nom')->all())->toBe(['Officiel', 'Grand titre', 'Diagonale']);
    ($this->forfait)('pro');
    $modeles = ModeleAffiche::ouverts($this->organisation, $type);
    expect($modeles->pluck('nom')->all())->toBe(['Officiel', 'Grand titre', 'Diagonale', 'Billet', 'Stade']);

    $images = $modeles->map(fn (ModeleAffiche $modele): string => Dessin::exemple($modele, $type, $this->organisation, [216, 270]));
    $images->each(fn (string $image) => expect(getimagesizefromstring($image))->toMatchArray([0 => 216, 1 => 270]));
    expect($images->unique())->toHaveCount(5);
})->with(TypeAffiche::cases());

test('un modèle d\'un autre forfait se voit mais ne sert pas', function () {
    $stade = ModeleAffiche::query()->where('composition', 'stade')->sole();
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ModelesDAffiches::class)->assertSee(['Officiel', 'Stade', 'forfait Pro'])->assertSee('Utiliser ce modèle')
        ->call('$set', 'type', 'classement')->assertOk();

    $affiche = dansOrganisation($this->organisation, fn () => Studio::creer($this->organisation, $this->admin, ['type' => 'poules', 'tournoi_id' => $this->tournoi->id, 'modele_affiche_id' => $stade->id]));
    expect($affiche->modele->composition)->toBe('officiel');
});

test('un tour terminé donne une affiche avec tous ses scores', function () {
    dansOrganisation($this->organisation, function (): void {
        $creer = fn (?string $tour) => Studio::creer($this->organisation, $this->admin, ['type' => 'tour', 'tournoi_id' => $this->tournoi->id, 'tour' => $tour]);
        expect(fn () => $creer('journee:1'))->toThrow(ValidationException::class, 'Aucun tour terminé');

        ($this->jouer)(1);
        $this->tournoi->rencontres()->where('journee', 2)->first()->forceFill(['score_domicile' => 0, 'score_exterieur' => 0, 'statut' => StatutRencontre::Termine])->save();
        expect(array_column(Contenu::toursTermines($this->tournoi), 'nom'))->toBe(['1re journée']);

        $affiche = $creer('journee:1');
        expect($affiche->tour)->toBe('journee:1')->and(Contenu::tour($affiche)['matchs'])->toHaveCount(2);
        $premiere = Studio::image($affiche, 'carre');
        $this->tournoi->rencontres()->where('journee', 1)->first()->forceFill(['score_domicile' => 5])->save();
        expect(Studio::image($affiche->fresh(), 'carre'))->not->toBe($premiere);
    });
});

test('une affiche pour chaque poule, une seule, ou toutes ensemble', function () {
    $poules = dansOrganisation($this->organisation, function (): array {
        $autre = tap((new Poule)->forceFill(['organisation_id' => $this->organisation->id, 'tournoi_id' => $this->tournoi->id, 'nom' => 'Poule B', 'ordre' => 2]))->save();
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $this->tournoi->id, 'poule_id' => $autre->id]);

        return $this->tournoi->poules()->orderBy('ordre')->pluck('nom', 'id')->all();
    });
    entrerDansLEspace($this->admin, $this->organisation);
    $creer = fn (?string $poule) => Livewire::test(ManageAffiches::class)->callAction('creer', ['type' => 'poules', 'tournoi_id' => $this->tournoi->id, 'poule_id' => $poule])->assertNotified($poule ? '2 affiches prêtes, une par poule.' : 'Votre affiche est prête.');
    $creer('chacune');
    expect(Affiche::query()->orderBy('id')->pluck('poule_id')->all())->toBe(array_keys($poules));
    $creer(null);
    $toutes = Affiche::query()->latest('id')->first();
    expect($toutes->poule_id)->toBeNull()->and(Contenu::poules($toutes))->toHaveCount(2)
        ->and(Contenu::poules(Affiche::query()->oldest('id')->first()))->toHaveCount(1);
});

test('une affiche par poule ne dépasse pas la limite du mois', function () {
    $this->organisation->forfait->forceFill(['affiches_par_mois' => 0])->save();
    dansOrganisation($this->organisation, function (): void {
        expect(fn () => Studio::creerParPoule($this->organisation->fresh(), $this->admin, ['type' => 'poules', 'tournoi_id' => $this->tournoi->id]))->toThrow(ValidationException::class, 'il vous en reste 0');
    });
    expect(Affiche::query()->withoutGlobalScopes()->exists())->toBeFalse();
});

test('l\'homme du match se choisit dans les deux équipes, ou s\'écrit', function () {
    [$match, $joueur, $intrus] = dansOrganisation($this->organisation, function (): array {
        $match = $this->tournoi->rencontres()->where('journee', 1)->first();
        ($this->jouer)(1);
        $joueur = Joueur::factory()->create(['equipe_id' => $match->equipe_domicile_id, 'prenom' => 'Awa', 'nom' => 'Koné', 'numero' => 9]);
        $intrus = Joueur::factory()->create(['equipe_id' => $this->tournoi->equipes()->whereNotIn('id', [$match->equipe_domicile_id, $match->equipe_exterieur_id])->value('id')]);

        return [$match->fresh(), $joueur, $intrus];
    });
    entrerDansLEspace($this->admin, $this->organisation);
    $donnees = ['type' => 'homme_du_match', 'rencontre_id' => $match->id];
    Livewire::test(ManageAffiches::class)->callAction('creer', [...$donnees, 'joueur_id' => $joueur->id])->assertNotified('Votre affiche est prête.');
    $affiche = Affiche::query()->sole();
    expect($affiche->nomDuJoueur())->toBe('Awa Koné')->and($affiche->equipeDuJoueur()->id)->toBe($match->equipe_domicile_id)
        ->and(getimagesize((string) Studio::image($affiche, 'story')))->toMatchArray([0 => 1080, 1 => 1920]);

    $ecrit = Studio::creer($this->organisation, $this->admin, [...$donnees, 'joueur_nom' => 'Yao', 'equipe_id' => $match->equipe_exterieur_id]);
    expect($ecrit->nomDuJoueur())->toBe('Yao')->and($ecrit->equipeDuJoueur()->id)->toBe($match->equipe_exterieur_id);
    expect(fn () => Studio::creer($this->organisation, $this->admin, [...$donnees, 'joueur_id' => $intrus->id]))->toThrow(ValidationException::class, 'homme du match');
    expect(fn () => Studio::creer($this->organisation, $this->admin, ['type' => 'homme_du_match', 'rencontre_id' => $this->tournoi->rencontres()->where('journee', 2)->value('id')]))->toThrow(ValidationException::class, 'pas encore de score');
});

test('l\'affiche du champion attend le champion', function () {
    dansOrganisation($this->organisation, function (): void {
        $creer = fn () => Studio::creer($this->organisation, $this->admin, ['type' => 'champion', 'tournoi_id' => $this->tournoi->id]);
        expect($creer)->toThrow(ValidationException::class, 'champion');
        // La finale jouée suffit, même si le champion n'est pas encore enregistré.
        [$gagnant, $perdant] = $this->tournoi->equipes()->take(2)->get()->all();
        (new Rencontre)->forceFill(['organisation_id' => $this->organisation->id, 'tournoi_id' => $this->tournoi->id, 'phase' => Rencontre::PHASE_TABLEAU, 'tour' => 1, 'ordre' => 1, 'numero' => 'Finale', 'est_publie' => true,
            'equipe_domicile_id' => $gagnant->id, 'equipe_exterieur_id' => $perdant->id, 'score_domicile' => 3, 'score_exterieur' => 1, 'statut' => StatutRencontre::Termine])->save();
        $affiche = $creer();
        expect(Contenu::champion($affiche->tournoi)?->id)->toBe($gagnant->id)->and(is_file((string) Studio::image($affiche, 'portrait')))->toBeTrue()
            ->and(array_column(Contenu::toursTermines($this->tournoi), 'nom'))->toBe(['Finale']);
    });
});

test('l\'aperçu montre l\'affiche en cours de conception, sans l\'enregistrer', function () {
    $match = dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()->first());
    $modele = ModeleAffiche::query()->where('composition', 'diagonale')->value('id');
    entrerDansLEspace($this->admin, $this->organisation);
    $page = Livewire::test(ManageAffiches::class)->mountAction('creer')->fillForm(['type' => 'match'])
        ->assertMountedActionModalSee('Exemple. Votre affiche apparaît ici')
        ->fillForm(['rencontre_id' => $match->id, 'titre' => 'Le choc', 'photos' => [UploadedFile::fake()->image('joueur.jpg', 900, 1200)]])
        ->assertMountedActionModalSee('Votre affiche, telle qu’elle sera créée.');
    preg_match('/apercu\/'.$modele.'\/match\?brouillon=([a-f0-9]{32})/', $page->getMountedActionModalHtml(), $trouve);
    expect($trouve)->not->toBeEmpty()->and(Affiche::query()->exists())->toBeFalse();

    $url = fn (?string $brouillon): string => route('affiche.apercu', ['organisation' => 'toumodi', 'modele' => $modele, 'type' => 'match', 'brouillon' => $brouillon]);
    $sienne = $this->actingAs($this->admin)->get($url($trouve[1]))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
    expect($this->get($url(null))->assertOk()->getContent())->not->toBe($sienne);
    $this->actingAs(User::factory()->avecDoubleAuthentification()->create())->get($url($trouve[1]))->assertForbidden();
});

test('le brouillon d\'une organisation ne s\'ouvre pas depuis une autre', function () {
    $brouillon = dansOrganisation($this->organisation, fn () => Studio::brouillon($this->organisation, ['type' => 'poules', 'tournoi_id' => $this->tournoi->id]));
    $autre = Organisation::factory()->create(['statut' => StatutOrganisation::Active]);
    $modele = ModeleAffiche::query()->where('composition', 'officiel')->first();
    dansOrganisation($autre, function () use ($autre, $modele, $brouillon): void {
        expect(Studio::brouillon($autre, ['type' => 'poules', 'tournoi_id' => $this->tournoi->id]))->toBeNull()
            ->and(Studio::apercu($autre, $modele, TypeAffiche::Poules, $brouillon))->toBe(Dessin::exemple($modele, TypeAffiche::Poules, $autre));
    });
});
