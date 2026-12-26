<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Rencontres\Pages\ListRencontres;
use App\Filament\Organisateur\Resources\Tournois\Pages\EditTournoi;
use App\Models\Actualite;
use App\Models\Annonce;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\AnnonceChangement;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use Livewire\Livewire;

beforeEach(function () {
    // Rubrique fermée par défaut : ouverte ici pour vérifier qu'elle marche encore.
    config(['app.actualites' => true]);
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);

    $this->tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['nom' => 'Coupe des quartiers', 'statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4,
            'qualifies_par_poule' => 2, 'date_debut' => '2027-03-06', 'date_fin' => '2027-03-20', 'lieu' => 'Toumodi']);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);

        return $tournoi;
    });
    $this->match = dansOrganisation($this->organisation, fn (): Rencontre => $this->tournoi->rencontres()->orderBy('numero')->first());
    entrerDansLEspace($this->admin, $this->organisation);
});

test('le texte de l\'annonce décrit le changement : report, horaire, lieu', function () {
    dansOrganisation($this->organisation, function (): void {
        $this->match->forceFill(['date_heure' => '2027-03-06 15:00', 'terrain' => 'Stade A'])->saveQuietly();
        $match = $this->match->fresh();

        $avant = AnnonceChangement::avant($match);
        $match->forceFill(['date_heure' => '2027-03-06 17:30'])->saveQuietly();
        expect(AnnonceChangement::preparer($match->fresh(), $avant))->sujet->toBe('Changement d’horaire')
            ->texte->toContain('se jouera à 17h30 au lieu de 15h00 au Stade A');

        $avant = AnnonceChangement::avant($match->fresh());
        $match->forceFill(['date_heure' => '2027-03-13 17:30', 'motif_report' => 'Pluie'])->saveQuietly();
        expect(AnnonceChangement::preparer($match->fresh(), $avant))->sujet->toBe('Changement de date')
            ->texte->toContain('est reporté au samedi 13 mars à 17h30 au Stade A')->texte->toContain('Motif : Pluie.');

        $avant = AnnonceChangement::avant($match->fresh());
        expect(AnnonceChangement::preparer($match->fresh(), $avant))->toBeNull();
    });
});

test('après avoir programmé un match, l\'organisateur publie l\'annonce déjà rédigée', function () {
    dansOrganisation($this->organisation, fn () => $this->match->forceFill(['date_heure' => '2027-03-06 15:00', 'terrain' => 'Stade A'])->saveQuietly());

    Livewire::test(ListRencontres::class)
        ->callTableAction('programmer', $this->match, ['date_heure' => '2027-03-07 16:00', 'terrain' => 'Stade A'])
        ->assertActionMounted('annoncerChangement')
        ->callMountedAction()
        ->assertNotified('Actualité publiée.');

    $actualite = dansOrganisation($this->organisation, fn () => Actualite::query()->sole());
    expect($actualite->titre)->toStartWith('Changement de date – ')
        ->and($actualite->est_publie)->toBeTrue()
        ->and($actualite->tournoi_id)->toBe($this->tournoi->id)
        ->and($actualite->contenu)->toContain('est reporté au dimanche 7 mars à 16h00');
});

test('après avoir changé les dates du tournoi, l\'annonce peut être un encart, ou rien du tout', function () {
    Livewire::test(EditTournoi::class, ['record' => $this->tournoi->ulid])
        ->fillForm(['date_debut' => '2027-03-13', 'date_fin' => '2027-03-27'])
        ->call('save')
        ->assertActionMounted('annoncerChangement')
        ->setActionData(['type' => 'annonce'])
        ->callMountedAction()
        ->assertNotified('Annonce publiée.');

    $annonce = dansOrganisation($this->organisation, fn () => Annonce::query()->sole());
    expect($annonce->texte)->toContain('Le tournoi Coupe des quartiers initialement prévu du 6 mars au 20 mars 2027 est reporté du 13 mars au 27 mars 2027 à Toumodi')
        ->and($annonce->emplacements)->toBe(['tournoi', 'accueil']);

    Livewire::test(EditTournoi::class, ['record' => $this->tournoi->ulid])
        ->fillForm(['description' => 'Nouveau texte'])
        ->call('save')
        ->assertActionNotMounted('annoncerChangement');
});

test('un gestionnaire de match programme sans qu\'une annonce lui soit proposée', function () {
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);
    entrerDansLEspace($gestionnaire, $this->organisation);

    Livewire::test(ListRencontres::class)
        ->callTableAction('programmer', $this->match, ['date_heure' => '2027-03-07 16:00', 'terrain' => 'Stade B'])
        ->assertActionNotMounted('annoncerChangement')
        ->assertNotified('Match programmé.');
});
