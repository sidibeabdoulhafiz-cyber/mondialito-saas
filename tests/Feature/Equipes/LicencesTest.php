<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutLicence;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Filament\Equipe\Resources\Equipes\RelationManagers\JoueursRelationManager as EffectifDuPresident;
use App\Filament\Organisateur\Resources\Licences\Pages\ManageLicences;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->organisation->ajouterMembre($this->president, RoleOrganisation::PresidentEquipe);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'licences_gratuites' => 2, 'date_debut' => '2027-01-10', 'date_fin' => '2027-02-20']);
        $this->equipe = Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id, 'president_id' => $this->president->id]);
        $this->joueurs = Joueur::factory()->count(3)->create(['equipe_id' => $this->equipe->id]);
        $this->enAttente = Equipe::factory()->create(['tournoi_id' => $this->tournoi->id]);
        Joueur::factory()->create(['equipe_id' => $this->enAttente->id]);
    });
});

test('l\'organisation crée les licences offertes, dans la limite du tournoi et pour les équipes inscrites seulement', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ManageLicences::class)
        ->callAction('generer', data: ['tournoi' => $this->tournoi->id])
        ->assertNotified('2 licences créées.');

    $licences = dansOrganisation($this->organisation, fn () => Licence::query()->orderBy('id')->get());

    expect($licences)->toHaveCount(2)
        ->and($licences->pluck('joueur_id')->all())->toBe($this->joueurs->take(2)->pluck('id')->all())
        ->and($licences->first()->numero_licence)->toMatch('/^MS-2027-[A-Z0-9]{5}$/')
        ->and($licences->first()->expire_at->toDateString())->toBe('2027-02-20');

    Livewire::test(ManageLicences::class)
        ->callAction('generer', data: ['tournoi' => $this->tournoi->id])
        ->assertNotified('Tous les joueurs des équipes inscrites ont déjà leur licence.');
});

test('le président obtient la licence d\'un joueur, jusqu\'à épuisement des licences offertes', function () {
    entrerDansLEspaceEquipe($this->president, $this->organisation);
    [$premier, $deuxieme, $troisieme] = $this->joueurs->all();

    $effectif = fn () => Livewire::test(EffectifDuPresident::class, ['ownerRecord' => $this->equipe, 'pageClass' => ViewEquipe::class]);
    $effectif()->callTableAction('obtenirLicence', $premier)->assertHasNoTableActionErrors();
    $effectif()->assertTableActionHidden('obtenirLicence', $premier)->callTableAction('obtenirLicence', $deuxieme);
    $effectif()->callTableAction('obtenirLicence', $troisieme)
        ->assertNotified('Plus de licence offerte pour votre équipe : contactez l’organisation.');

    expect(dansOrganisation($this->organisation, fn () => Licence::query()->count()))->toBe(2);

    // Une équipe pas (ou plus) inscrite n'obtient pas de licence.
    dansOrganisation($this->organisation, fn () => Equipe::query()->whereKey($this->equipe->id)->update(['statut' => StatutEquipe::EnAttente]));
    Livewire::test(EffectifDuPresident::class, ['ownerRecord' => $this->equipe->fresh(), 'pageClass' => ViewEquipe::class])
        ->assertTableActionHidden('obtenirLicences');
});

test('la carte publique dit si la licence est valide, sans être indexée', function () {
    $licence = dansOrganisation($this->organisation, fn () => Licence::factory()->create(['joueur_id' => $this->joueurs->first()->id]));
    $url = 'http://toumodi.'.config('app.domaine').'/licence/'.$licence->numero_licence;

    $this->get($url)->assertOk()
        ->assertSee($this->joueurs->first()->nomComplet())
        ->assertSee('Licence valide')
        ->assertSee('noindex', false);

    dansOrganisation($this->organisation, fn () => $licence->update(['statut' => StatutLicence::Suspendue]));
    $this->get($url)->assertSee('Licence suspendue');

    $this->get('http://toumodi.'.config('app.domaine').'/licence/MS-2026-ZZZZZ')->assertNotFound();
});
