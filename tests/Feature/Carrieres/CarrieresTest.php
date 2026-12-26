<?php

use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Plateforme\Resources\Carrieres\Pages\ManageSportifs;
use App\Models\Club;
use App\Models\Entraineur;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Sportif;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Carrieres\Carrieres;
use App\Support\OrganisationCourante;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Fiche d'un joueur dans un nouveau tournoi de l'organisation donnée.
 */
function ficheDans(Organisation $organisation, array $donnees): Joueur
{
    return dansOrganisation($organisation, function () use ($donnees): Joueur {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]);
        $equipe = Equipe::factory()->for($tournoi)->create();

        return Joueur::factory()->for($equipe)->create($donnees);
    });
}

beforeEach(function () {
    $this->toumodi = Organisation::factory()->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->bouake = Organisation::factory()->create(['statut' => StatutOrganisation::Active, 'slug' => 'bouake', 'nom' => 'Coupe de Bouaké']);
});

test('un même sportif garde sa carrière d\'une organisation à l\'autre, jamais deux homonymes sans même date', function () {
    $premier = ficheDans($this->toumodi, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => '2005-03-01']);
    $suite = ficheDans($this->bouake, ['prenom' => 'AWA', 'nom' => 'Kone', 'date_naissance' => '2005-03-01']);
    $homonyme = ficheDans($this->bouake, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => '2009-07-12']);
    $sansDate = ficheDans($this->bouake, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => null]);

    $carriere = fn (Joueur $joueur) => app(OrganisationCourante::class)->sansFiltre(fn () => $joueur->fresh()->sportif_id);

    expect($carriere($premier))->not->toBeNull()->toBe($carriere($suite))
        ->and($carriere($homonyme))->not->toBe($carriere($premier))
        ->and($carriere($sansDate))->not->toBe($carriere($premier))
        ->and(Sportif::query()->count())->toBe(3);
});

test('la page publique montre la carrière dans toutes les organisations', function () {
    $premier = ficheDans($this->toumodi, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => '2005-03-01']);
    ficheDans($this->bouake, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => '2005-03-01']);
    $sportif = Sportif::query()->sole();

    $this->get('http://toumodi.'.config('app.domaine').'/joueurs/'.$sportif->slug)->assertOk()
        ->assertSee('Awa Koné')->assertSee('2 tournois')->assertSee('(Coupe de Bouaké)');

    dansOrganisation($this->toumodi, fn () => $premier->equipe->tournoi->forceFill(['statut' => StatutTournoi::Brouillon])->save());
    $this->get('http://toumodi.'.config('app.domaine').'/joueurs/'.$sportif->slug)->assertOk()->assertSee('1 tournoi');
});

test('la fusion de deux carrières refuse deux fiches d\'un même tournoi', function () {
    $a = ficheDans($this->toumodi, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => null]);
    $b = ficheDans($this->bouake, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => null]);
    [$garde, $doublon] = Sportif::query()->orderBy('id')->get()->all();

    Carrieres::fusionner($garde, $doublon);
    expect(Sportif::query()->count())->toBe(1)
        ->and(app(OrganisationCourante::class)->sansFiltre(fn () => Joueur::query()->where('sportif_id', $garde->id)->count()))->toBe(2);

    $c = dansOrganisation($this->toumodi, fn () => Joueur::factory()->for($a->equipe)->create(['prenom' => 'Moussa', 'nom' => 'Traoré']));
    $autre = Sportif::query()->whereKeyNot($garde->id)->sole();
    expect(fn () => Carrieres::fusionner($garde, $autre))->toThrow(ValidationException::class, 'ce sont deux personnes différentes');
});

test('la plateforme fusionne un doublon puis détache une fiche', function () {
    ficheDans($this->toumodi, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => null]);
    $b = ficheDans($this->bouake, ['prenom' => 'Awa', 'nom' => 'Koné', 'date_naissance' => null]);
    [$garde, $doublon] = Sportif::query()->orderBy('id')->get()->all();

    $this->actingAs(User::factory()->superAdmin()->create());
    Filament::setCurrentPanel(Filament::getPanel('plateforme'));

    Livewire::test(ManageSportifs::class)
        ->assertSee('Coupe de Bouaké')
        ->callTableAction('fusionner', $garde, ['doublon' => $doublon->id])->assertNotified('Carrières fusionnées.')
        ->callTableAction('detacher', $garde, ['joueur' => $b->id])->assertNotified('Fiche détachée.');

    expect(Sportif::query()->count())->toBe(2)->and(Sportif::query()->find($doublon->id))->toBeNull();
});

test('une équipe du même président garde son club d\'un tournoi à l\'autre, avec son bilan', function () {
    $president = User::factory()->create();
    $creer = fn (Organisation $organisation, string $nom) => dansOrganisation($organisation, fn () => Equipe::factory()
        ->for(Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]))->create(['nom' => $nom, 'president_id' => $president->id]));

    $premiere = $creer($this->toumodi, 'AS Résidentiel');
    $suite = $creer($this->bouake, 'as residentiel');
    $autrePresident = dansOrganisation($this->bouake, fn () => Equipe::factory()->for(Tournoi::factory()->create())->create(['nom' => 'AS Résidentiel']));

    $club = Club::query()->findOrFail($premiere->fresh()->club_id);
    expect($suite->fresh()->club_id)->toBe($club->id)->and($autrePresident->fresh()->club_id)->not->toBe($club->id);

    $this->get('http://toumodi.'.config('app.domaine').'/clubs/'.$club->slug)->assertOk()
        ->assertSee('AS Résidentiel')->assertSee('2 tournois')->assertSee('(Coupe de Bouaké)');
});

test('un entraîneur garde sa fiche d\'une équipe du même président à l\'autre ; un homonyme sans lien en a une autre', function () {
    $president = User::factory()->create(['name' => 'Moussa Traoré']);
    $creer = fn (Organisation $organisation, string $nom, ?int $presidentId, string $entraineur) => dansOrganisation($organisation, fn () => Equipe::factory()
        ->for(Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]))->create(['nom' => $nom, 'president_id' => $presidentId, 'entraineur' => $entraineur]));

    $premiere = $creer($this->toumodi, 'AS Résidentiel', $president->id, 'Yao Kouassi');
    $suite = $creer($this->bouake, 'AS Résidentiel', $president->id, 'YAO KOUASSI');
    $homonyme = $creer($this->bouake, 'FC Air France', User::factory()->create()->id, 'Yao Kouassi');

    $fiche = fn (Equipe $equipe) => app(OrganisationCourante::class)->sansFiltre(fn () => $equipe->fresh()->entraineur_id);
    expect($fiche($premiere))->not->toBeNull()->toBe($fiche($suite))->and($fiche($homonyme))->not->toBe($fiche($premiere));

    $entraineur = Entraineur::query()->findOrFail($fiche($premiere));
    $site = 'http://toumodi.'.config('app.domaine');
    $this->get($site.'/entraineurs/'.$entraineur->slug)->assertOk()->assertSee('Yao Kouassi')->assertSee('2 équipes')->assertSee('(Coupe de Bouaké)');
    $this->get($site.'/presidents/'.$president->ulid)->assertOk()->assertSee('Moussa Traoré')->assertSee('Président d’équipe')->assertDontSee($president->email);
    $this->get($site.'/presidents/'.User::factory()->create()->ulid)->assertNotFound();
    $this->get($site.'/presidents/'.$president->id)->assertNotFound();

    // Sans entraîneur, l'équipe quitte sa fiche.
    dansOrganisation($this->toumodi, fn () => $premiere->fresh()->update(['entraineur' => null]));
    expect($fiche($premiere))->toBeNull();
});
