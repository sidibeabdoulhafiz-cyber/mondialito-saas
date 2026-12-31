<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeAffiche;
use App\Enums\TypeConception;
use App\Filament\Organisateur\Resources\Affiches\Pages\ManageAffiches;
use App\Filament\Organisateur\Resources\Conceptions\Pages\ManageConceptions;
use App\Filament\Plateforme\Resources\Conceptions\Pages\ManageConceptions as ConceptionsPlateforme;
use App\Filament\Plateforme\Resources\ModelesAffiche\Pages\ManageModelesAffiche;
use App\Models\Affiche;
use App\Models\Conception;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Models\Partenaire;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Affiches\Conceptions;
use App\Support\Affiches\Studio;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    Storage::fake('public');
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Proprietaire)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'couleur' => '#0C2AA8']);
    $this->organisation->forceFill(['forfait_id' => Forfait::query()->where('slug', 'gratuit')->value('id')])->save();
    $this->tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);

        return $tournoi;
    });
    $this->match = dansOrganisation($this->organisation, fn () => tap($this->tournoi->rencontres()->orderBy('id')->first())->update(['date_heure' => '2027-01-16 16:00']));
});

function forfaitDeLOrganisation(string $slug): void
{
    test()->organisation->forceFill(['forfait_id' => Forfait::query()->where('slug', $slug)->value('id')])->save();
    test()->organisation->refresh();
}

test('l\'affiche de match se fait seule depuis une photo, puis se refait quand le match change', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageAffiches::class)
        ->callAction('creer', ['type' => 'match', 'rencontre_id' => $this->match->id, 'photos' => [UploadedFile::fake()->image('joueur.jpg', 900, 1200)], 'accord' => true, 'places' => 'Tribune 1 000 F'])
        ->assertNotified('Votre affiche est prête.');

    $affiche = Affiche::query()->with('modele')->sole();
    expect($affiche->photos)->toHaveCount(1)->and($affiche->modele->nom)->toBe('Officiel');
    Storage::disk('local')->assertExists($affiche->photos[0]);

    $premiere = Studio::image($affiche, 'portrait');
    expect(getimagesize($premiere))->toMatchArray([0 => 1080, 1 => 1350]);

    $this->match->update(['date_heure' => '2027-01-17 15:00']);
    expect(Studio::image($affiche->fresh(), 'portrait'))->not->toBe($premiere)->and(is_file($premiere))->toBeFalse();

    $affiche->delete();
    Storage::disk('local')->assertMissing($affiche->photos[0]);
});

test('sans accord de la personne photographiée, pas d\'affiche', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageAffiches::class)
        ->callAction('creer', ['type' => 'match', 'rencontre_id' => $this->match->id, 'photos' => [UploadedFile::fake()->image('joueur.jpg', 900, 1200)], 'accord' => false])
        ->assertHasFormErrors(['accord']);

    expect(Affiche::query()->exists())->toBeFalse();
});

test('programme, poules et classement se dessinent avec chaque modèle', function (string $type) {
    dansOrganisation($this->organisation, function () use ($type): void {
        foreach (ModeleAffiche::ouverts($this->organisation, TypeAffiche::from($type))->pluck('id') as $modele) {
            $affiche = Studio::creer($this->organisation, $this->admin, ['type' => $type, 'tournoi_id' => $this->tournoi->id, 'modele_affiche_id' => $modele]);
            expect($affiche->modele_affiche_id)->toBe($modele)->and(getimagesize(Studio::image($affiche, 'carre')))->toMatchArray([0 => 1080, 1 => 1080]);
        }
    });
})->with(['programme', 'poules', 'classement']);

test('une affiche sans contenu est refusée avec une raison claire', function () {
    dansOrganisation($this->organisation, function (): void {
        expect(fn () => Studio::creer($this->organisation, $this->admin, ['type' => 'tableau', 'tournoi_id' => $this->tournoi->id]))->toThrow(ValidationException::class, 'tableau final publié');
        expect(fn () => Studio::creer($this->organisation, $this->admin, ['type' => 'resultat', 'rencontre_id' => $this->match->id]))->toThrow(ValidationException::class, 'pas encore de score');
        $this->match->forceFill(['score_domicile' => 2, 'score_exterieur' => 1, 'statut' => StatutRencontre::Termine])->save();
        expect(Studio::creer($this->organisation, $this->admin, ['type' => 'resultat', 'rencontre_id' => $this->match->id])->exists)->toBeTrue();
    });
});

test('la console règle les types, le nombre par mois, les partenaires et le fichier d\'impression', function () {
    dansOrganisation($this->organisation, function (): void {
        $creer = fn (array $plus = []) => Studio::creer($this->organisation, $this->admin, ['type' => 'match', 'rencontre_id' => $this->match->id, ...$plus]);
        expect(fn () => $creer(['type' => 'remerciement', 'tournoi_id' => $this->tournoi->id]))->toThrow(ValidationException::class, 'pas comprise');

        $partenaires = collect(range(1, 3))->map(fn (int $i): int => Partenaire::query()->create(['nom' => 'Partenaire '.$i])->id)->all();
        $this->organisation->forfait->update(['affiches_partenaires' => 2, 'affiches_par_mois' => 1]);
        expect(fn () => $creer(['partenaires' => $partenaires]))->toThrow(ValidationException::class, '2 partenaire');
        $creer(['partenaires' => array_slice($partenaires, 0, 2)]);
        expect(fn () => $creer())->toThrow(ValidationException::class, 'toutes les affiches');
    });

    $affiche = dansOrganisation($this->organisation, fn () => Affiche::query()->sole());
    $url = fn (string $format): string => route('affiche', ['organisation' => 'toumodi', 'affiche' => $affiche->ulid, 'format' => $format]);
    $this->actingAs($this->admin)->get($url('portrait'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get($url('impression'))->assertForbidden();
    forfaitDeLOrganisation('pro-max');
    $this->get($url('impression'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(User::factory()->avecDoubleAuthentification()->create())->get($url('portrait'))->assertForbidden();
});

test('la plateforme ajoute un modèle et choisit ses forfaits', function () {
    $this->actingAs(User::factory()->superAdmin()->create());
    Filament::setCurrentPanel('plateforme');
    $pro = Forfait::query()->where('slug', 'pro')->value('id');
    Livewire::test(ManageModelesAffiche::class)
        ->callAction('create', ['nom' => 'Stade de nuit', 'decor' => 'image', 'image' => UploadedFile::fake()->image('fond.jpg', 1080, 1920), 'teinte' => 40, 'types' => ['match'], 'forfaits' => [$pro], 'est_actif' => true, 'ordre' => 9])
        ->assertHasNoFormErrors();

    $noms = fn (string $type) => ModeleAffiche::ouverts($this->organisation->refresh(), TypeAffiche::from($type))->pluck('nom');
    expect($noms('match'))->not->toContain('Stade de nuit');
    forfaitDeLOrganisation('pro');
    expect($noms('match'))->toContain('Stade de nuit')->and($noms('programme'))->not->toContain('Stade de nuit');

    $modele = ModeleAffiche::query()->where('nom', 'Stade de nuit')->sole();
    dansOrganisation($this->organisation, function () use ($modele): void {
        $affiche = Studio::creer($this->organisation, $this->admin, ['type' => 'match', 'rencontre_id' => $this->match->id, 'modele_affiche_id' => $modele->id]);
        expect(is_file((string) Studio::image($affiche, 'story')))->toBeTrue();
        $modele->delete();
        expect(is_file((string) Studio::image($affiche->fresh(), 'story')))->toBeTrue();
    });
});

test('Pro fait concevoir ses affiches de match, Pro Max aussi celles des partenaires ; l\'impression se paie à part', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    entrerDansLEspace($this->admin, $this->organisation);
    expect(Conceptions::types($this->organisation->refresh()))->toBe([]);

    forfaitDeLOrganisation('pro');
    expect(array_keys(Conceptions::types($this->organisation)))->toBe(['tournoi', 'match', 'poules', 'resultat']);
    expect(fn () => Conceptions::demander($this->organisation, $this->admin, $this->tournoi, TypeConception::Partenaires, 'Tous nos partenaires'))->toThrow(ValidationException::class);

    forfaitDeLOrganisation('pro-max');
    Livewire::test(ManageConceptions::class)
        ->callAction('demander', ['tournoi_id' => $this->tournoi->id, 'type' => 'partenaires', 'consigne' => 'Les logos de nos dix partenaires', 'impression' => 'Une bâche de 3 m'])
        ->assertHasNoFormErrors();
    $conception = Conception::query()->sole();

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel('plateforme');
    Livewire::test(ConceptionsPlateforme::class)->callTableAction('chiffrer', $conception, ['prix' => 45000])->assertHasNoTableActionErrors();
    Livewire::test(ConceptionsPlateforme::class)->callTableAction('livrer', $conception, ['fichier' => UploadedFile::fake()->create('bache.pdf', 200, 'application/pdf')])->assertHasNoTableActionErrors();

    entrerDansLEspace($this->admin, $this->organisation);
    $conception->refresh();
    expect($conception->statut)->toBe('livree')->and($conception->impression_prix)->toBe(45000)->and($conception->impression_acceptee_at)->toBeNull();
    $this->get(route('conception', ['organisation' => 'toumodi', 'conception' => $conception->id]))->assertOk()->assertDownload();
    expect(fn () => Conceptions::accepterLImpression($conception, $this->admin, 40000))->toThrow(ValidationException::class);
    Livewire::test(ManageConceptions::class)->callTableAction('accepter', $conception);
    expect($conception->refresh()->impression_acceptee_at)->not->toBeNull();
});
