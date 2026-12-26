<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeAffiche;
use App\Filament\Organisateur\Resources\Diapos\Pages\ManageDiapos;
use App\Filament\Organisateur\Resources\Partenaires\Pages\ManagePartenaires;
use App\Filament\Organisateur\Resources\ThemesTournoi\Pages\ManageThemesTournoi;
use App\Models\Actualite;
use App\Models\Annonce;
use App\Models\Diapo;
use App\Models\Equipe;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Partenaire;
use App\Models\Rencontre;
use App\Models\ThemeTournoi;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Affiches\Studio;
use App\Support\Gd;
use App\Support\Marque;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Logo d'une ou deux couleurs, posé sur le disque public.
 *
 * @param  array{int, int, int}  $couleur
 * @param  array{int, int, int}|null  $seconde
 */
function logoDeTournoi(string $nom, array $couleur, ?array $seconde = null): string
{
    $image = imagecreatetruecolor(80, 80);
    imagefill($image, 0, 0, imagecolorallocate($image, ...$couleur));

    if ($seconde) {
        imagefilledrectangle($image, 0, 0, 80, 25, imagecolorallocate($image, ...$seconde));
    }

    ob_start();
    imagepng($image);
    Storage::disk('public')->put($nom, (string) ob_get_clean());

    return $nom;
}

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'logo' => logoDeTournoi('organisation.png', [120, 0, 160]), 'couleur' => '#7800A0']);
    $this->site = 'http://toumodi.'.config('app.domaine');

    dansOrganisation($this->organisation, function () {
        $this->vert = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours, 'nom' => 'Coupe verte', 'logo' => logoDeTournoi('vert.png', [0, 130, 60], [255, 200, 0])]);
        $this->rouge = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours, 'nom' => 'Coupe rouge', 'logo' => logoDeTournoi('rouge.png', [190, 20, 40])]);
        $this->simple = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours, 'nom' => 'Coupe simple']);
        [$lions, $aigles] = collect(['Lions', 'Aigles'])->map(fn (string $nom) => Equipe::factory()->create(['tournoi_id' => $this->vert->id, 'nom' => $nom, 'statut' => StatutEquipe::Inscrite]))->all();
        $this->match = tap(Rencontre::factory()->create(['tournoi_id' => $this->vert->id, 'equipe_domicile_id' => $lions->id, 'equipe_exterieur_id' => $aigles->id])
            ->forceFill(['statut' => StatutRencontre::Termine, 'score_domicile' => 2, 'score_exterieur' => 1, 'est_publie' => true]))->save();
        $this->match = Rencontre::query()->sole();
    });
});

test('la couleur d’un tournoi vient de son logo, sauf si l’organisateur en choisit une', function () {
    expect($this->vert->couleur)->toBe('#00823C')->and($this->rouge->couleur)->toBe('#BE1428')->and($this->simple->couleur)->toBeNull();

    dansOrganisation($this->organisation, function () {
        $this->vert->update(['couleur' => '#123456']);
        expect($this->vert->fresh()->couleur)->toBe('#123456');
        $this->vert->update(['couleur' => null]);
        expect($this->vert->fresh()->couleur)->toBe('#00823C');
        $this->vert->update(['logo' => null]);
        expect($this->vert->fresh()->couleur)->toBeNull();
    });
});

test('chaque page prend le logo et la couleur de son tournoi, sans toucher à l’organisation', function () {
    $offre = dansOrganisation($this->organisation, fn () => OffreBillet::query()->create(['tournoi_id' => $this->rouge->id, 'libelle' => 'Tribune', 'prix' => 0]));
    $vert = '--couleur-principale: #00823C';
    $rouge = '--couleur-principale: #BE1428';
    $organisation = '--couleur-principale: #7800A0';
    $page = $this->site.'/tournois/'.$this->vert->slug;

    foreach ([$page, $page.'/statistiques', $page.'/comment-se-joue', $page.'/matchs/'.$this->match->ulid] as $adresse) {
        $this->get($adresse)->assertOk()->assertSee($vert, false)->assertSee('vert.png')->assertDontSee('rouge.png')->assertDontSee('organisation.png');
    }

    $this->get($this->site.'/billets/'.$offre->ulid)->assertOk()->assertSee($rouge, false)->assertSee('rouge.png')->assertDontSee('vert.png');
    $this->get($this->site.'/tournois/'.$this->simple->slug)->assertOk()->assertSee($organisation, false)->assertSee('organisation.png')->assertDontSee('vert.png');
    $this->get($this->site.'/palmares')->assertOk()->assertSee($organisation, false)->assertSee('organisation.png')->assertDontSee('vert.png');
    $this->get($page.'/tv')->assertOk()->assertSee('vert.png')->assertSee(Marque::teintes(Marque::pour($this->organisation, $this->vert))['nuit'], false)->assertDontSee('organisation.png');

    expect($this->organisation->fresh()->only(['logo', 'couleur']))->toBe(['logo' => 'organisation.png', 'couleur' => '#7800A0']);
});

test('les partenaires et les annonces d’un tournoi ne passent jamais sur un autre', function () {
    dansOrganisation($this->organisation, function () {
        foreach ([[$this->vert->id, 'du vert'], [$this->rouge->id, 'du rouge'], [null, 'pour tous']] as [$tournoi, $nom]) {
            Partenaire::query()->create(['tournoi_id' => $tournoi, 'nom' => 'Sponsor '.$nom]);
            Annonce::query()->create(['tournoi_id' => $tournoi, 'titre' => 'Annonce '.$nom, 'emplacements' => ['tournoi']]);
        }
    });

    foreach (['', '/statistiques', '/matchs/'.$this->match->ulid, '/tv'] as $suite) {
        $this->get($this->site.'/tournois/'.$this->vert->slug.$suite)->assertOk()
            ->assertSee('Sponsor du vert')->assertSee('Sponsor pour tous')->assertDontSee('Sponsor du rouge')
            ->assertSee('Annonce du vert')->assertSee('Annonce pour tous')->assertDontSee('Annonce du rouge');
    }

    $this->get($this->site.'/')->assertOk()->assertDontSee('Sponsor du vert')->assertDontSee('Sponsor du rouge');
});

test('une affiche garde seulement les partenaires de son tournoi', function () {
    dansOrganisation($this->organisation, function () {
        [$vert, $rouge, $tous] = collect([$this->vert->id, $this->rouge->id, null])->map(fn (?int $id) => Partenaire::query()->create(['tournoi_id' => $id, 'nom' => 'Sponsor '.$id]))->all();
        $affiche = Studio::creer($this->organisation, $this->admin, ['type' => TypeAffiche::Partenaires->value, 'tournoi_id' => $this->vert->id, 'partenaires' => [$vert->id, $rouge->id, $tous->id]]);

        expect($affiche->partenaires)->toBe([$vert->id, $tous->id]);
    });
});

test('l’affiche est aux couleurs du tournoi, pas à celles de l’organisation', function () {
    $couleurDuFond = fn (Tournoi $tournoi): array => dansOrganisation($this->organisation, function () use ($tournoi): array {
        $partenaire = Partenaire::query()->create(['nom' => 'Mairie']);
        $affiche = Studio::creer($this->organisation, $this->admin, ['type' => TypeAffiche::Partenaires->value, 'tournoi_id' => $tournoi->id, 'partenaires' => [$partenaire->id]]);
        $image = imagecreatefromstring((string) file_get_contents((string) Studio::image($affiche, 'carre')));
        // Dans la marge : seulement le fond.
        $pixel = imagecolorat($image, 30, 540);

        return [($pixel >> 16) & 0xFF, ($pixel >> 8) & 0xFF];
    });
    [$r1, $v1] = $couleurDuFond($this->vert);
    [$r2, $v2] = $couleurDuFond($this->rouge);

    expect($v1)->toBeGreaterThan($r1)->and($r2)->toBeGreaterThan($v2);
})->skip(fn (): bool => ! Gd::disponible(), 'GD absent');

test('les textes restent lisibles quelle que soit la couleur du logo', function (string $couleur) {
    $teintes = Marque::teintes(new Organisation(['nom' => 'Essai', 'couleur' => $couleur]));

    expect(Marque::contraste(Gd::rgb($teintes['nuit']), [255, 255, 255]))->toBeGreaterThanOrEqual(7.0)
        ->and(Marque::contraste(Gd::rgb($teintes['vif']), [255, 255, 255]))->toBeGreaterThanOrEqual(4.5)
        ->and(Marque::contraste(Gd::rgb($teintes['accent']), Gd::rgb($teintes['nuit'])))->toBeGreaterThanOrEqual(4.5);
})->with(['#FEF503', '#FFFFFF', '#000000', '#0C00FF', '#FF7A00', '#00823C']);

test('l’organisateur règle le carrousel de l’accueil et celui d’un tournoi', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageDiapos::class)->callAction('create', ['titre' => 'Bienvenue à tous', 'est_active' => true])->assertHasNoActionErrors();
    Livewire::test(ManageDiapos::class)->callAction('create', ['tournoi_id' => $this->rouge->id, 'titre' => 'Rouge en fête', 'est_active' => true])->assertHasNoActionErrors();

    $this->get($this->site.'/')->assertSee('Bienvenue à tous')->assertDontSee('Rouge en fête');
    $this->get($this->site.'/tournois/'.$this->rouge->slug)->assertSee('Rouge en fête')->assertDontSee('Bienvenue à tous');
    // Sans diapositive, le carrousel du tournoi montre ses propres matchs.
    $this->get($this->site.'/tournois/'.$this->vert->slug)->assertSee('Matchs à la une')->assertSee('Voir le résumé')->assertDontSee('Rouge en fête');
});

test('un match non publié ne passe pas par le carrousel, et la une vient de l’accueil', function () {
    config(['app.actualites' => true]);
    dansOrganisation($this->organisation, function () {
        Diapo::query()->create(['tournoi_id' => $this->vert->id, 'rencontre_id' => $this->match->id, 'titre' => 'Match caché']);
        $this->match->forceFill(['est_publie' => false])->save();
        Actualite::query()->create(['titre' => 'Grande finale', 'contenu' => 'Texte', 'est_publie' => true, 'published_at' => now()->subHour(), 'a_la_une' => true]);
    });

    $this->get($this->site.'/tournois/'.$this->vert->slug)->assertOk()->assertDontSee('Match caché');
    $this->get($this->site.'/')->assertOk()->assertSee('Lire l’article');
});

test('le thème d’une édition n’habille que ses tournois', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageThemesTournoi::class)->callAction('create', ['nom' => '10e édition', 'cadre_marge' => 20])->assertHasNoActionErrors();
    $theme = dansOrganisation($this->organisation, function () {
        $theme = ThemeTournoi::query()->sole();
        $theme->update(['cadre_logo' => logoDeTournoi('cadre.png', [200, 150, 0]), 'element_tournant' => logoDeTournoi('tour.png', [200, 150, 0])]);
        $this->vert->update(['theme_tournoi_id' => $theme->id]);

        return $theme;
    });

    $this->get($this->site.'/tournois/'.$this->vert->slug)->assertSee('cadre.png')->assertSee('tour.png');
    $this->get($this->site.'/tournois/'.$this->rouge->slug)->assertDontSee('cadre.png')->assertDontSee('tour.png');
    dansOrganisation($this->organisation, fn () => $theme->delete());
    $this->get($this->site.'/tournois/'.$this->vert->slug)->assertOk()->assertDontSee('cadre.png');
});

test('carrousel, thèmes et partenaires restent dans leur organisation', function () {
    $autre = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::Active, 'slug' => 'bouake']);
    dansOrganisation($this->organisation, function () {
        Diapo::query()->create(['titre' => 'Diapo de Toumodi']);
        ThemeTournoi::query()->create(['nom' => 'Thème de Toumodi']);
        Partenaire::query()->create(['nom' => 'Partenaire de Toumodi']);
    });
    entrerDansLEspace($this->admin, $autre);

    Livewire::test(ManageDiapos::class)->assertOk()->assertDontSee('Diapo de Toumodi');
    Livewire::test(ManageThemesTournoi::class)->assertOk()->assertDontSee('Thème de Toumodi');
    Livewire::test(ManagePartenaires::class)->assertOk()->assertDontSee('Partenaire de Toumodi');
    $this->get('http://bouake.'.config('app.domaine').'/')->assertOk()->assertDontSee('Diapo de Toumodi');
});
