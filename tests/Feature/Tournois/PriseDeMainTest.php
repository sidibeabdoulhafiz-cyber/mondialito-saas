<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\Pages\FeuilleDuMatch;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\PriseDeMain;
use App\Support\Tournois\Resultats;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create(['name' => 'Admin Toumodi']);
    $this->gestionnaire = User::factory()->create(['name' => 'Awa Gestion']);
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->gestionnaire, RoleOrganisation::GestionnaireMatch);

    $this->rencontre = dansOrganisation($this->organisation, function () {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);
        $rencontre = $tournoi->rencontres()->orderBy('id')->first();
        Joueur::factory()->create(['equipe_id' => $rencontre->equipe_domicile_id]);
        Resultats::demarrer($rencontre);

        return $rencontre->fresh();
    });
    $this->joueur = dansOrganisation($this->organisation, fn () => Joueur::query()->where('equipe_id', $this->rencontre->equipe_domicile_id)->sole());
});

test('celui qui saisit prend la main ; un autre opérateur est refusé, même sur le score', function () {
    entrerDansLEspace($this->gestionnaire, $this->organisation);
    Livewire::test(FeuilleDuMatch::class, ['record' => $this->rencontre->ulid])
        ->callAction('but', ['joueur' => $this->joueur->id, 'minute' => 12, 'type' => 'normal'])
        ->assertNotified('But enregistré.');

    $rencontre = $this->rencontre->fresh();
    expect($rencontre->operateur_id)->toBe($this->gestionnaire->id)
        ->and($rencontre->operateur_jusqu_au->isFuture())->toBeTrue();

    $this->actingAs($this->admin);
    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($rencontre, 3, 0, true)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Awa Gestion tient la feuille de ce match');

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(FeuilleDuMatch::class, ['record' => $this->rencontre->ulid])
        ->assertSee('Awa Gestion tient cette feuille')
        ->assertActionVisible('reprendreLaMain')
        ->callAction('but', ['joueur' => $this->joueur->id, 'minute' => 30, 'type' => 'normal'])
        ->assertNotified('Awa Gestion tient la feuille de ce match jusqu’à '.$rencontre->operateur_jusqu_au->format('H\hi').'. Demandez-lui de rendre la main, ou à l’administration de la reprendre.');

    expect(dansOrganisation($this->organisation, fn () => $rencontre->buts()->count()))->toBe(1);
});

test('la main expire après dix minutes sans saisie', function () {
    dansOrganisation($this->organisation, fn () => PriseDeMain::prendre($this->rencontre, $this->gestionnaire));

    $this->travel(PriseDeMain::DUREE_MINUTES + 1)->minutes();
    $this->actingAs($this->admin);

    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::ajouterBut($this->rencontre->fresh(), $this->joueur->id, 40);
    });

    expect(dansOrganisation($this->organisation, fn () => PriseDeMain::operateur($this->rencontre->fresh())))->toBeNull();
});

test('rendre la main la libère ; l\'administration peut la reprendre, c\'est noté au journal', function () {
    dansOrganisation($this->organisation, fn () => PriseDeMain::prendre($this->rencontre, $this->gestionnaire));

    expect(fn () => dansOrganisation($this->organisation, fn () => PriseDeMain::prendre($this->rencontre->fresh(), $this->admin)))
        ->toThrow(RegleTournoiEnfreinte::class);

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(FeuilleDuMatch::class, ['record' => $this->rencontre->ulid])
        ->callAction('reprendreLaMain')
        ->assertNotified('Vous avez la main sur cette feuille.');

    expect($this->rencontre->fresh()->operateur_id)->toBe($this->admin->id)
        ->and(dansOrganisation($this->organisation, fn () => $this->rencontre->evenements()->where('type', 'main')->latest('id')->value('details')))
        ->toBe('Main reprise à Awa Gestion');

    Livewire::test(FeuilleDuMatch::class, ['record' => $this->rencontre->ulid])
        ->callAction('rendreLaMain');
    expect($this->rencontre->fresh()->operateur_id)->toBeNull();

    // Un gestionnaire ne peut pas reprendre la main à quelqu'un d'autre.
    dansOrganisation($this->organisation, fn () => PriseDeMain::prendre($this->rencontre->fresh(), $this->admin));
    expect(fn () => dansOrganisation($this->organisation, fn () => PriseDeMain::prendre($this->rencontre->fresh(), $this->gestionnaire, reprise: true)))
        ->toThrow(RegleTournoiEnfreinte::class);
});

test('valider la feuille rend la main', function () {
    entrerDansLEspace($this->gestionnaire, $this->organisation);
    dansOrganisation($this->organisation, fn () => PriseDeMain::prendre($this->rencontre, $this->gestionnaire));
    dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($this->rencontre->fresh(), 0, 0, true));

    $this->actingAs($this->admin);
    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::valider($this->rencontre->fresh()));

    expect($this->rencontre->fresh()->operateur_id)->toBeNull();
});
