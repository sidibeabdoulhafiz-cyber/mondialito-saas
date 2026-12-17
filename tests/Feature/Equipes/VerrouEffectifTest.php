<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Resources\Equipes\Pages\ViewEquipe;
use App\Filament\Equipe\Resources\Equipes\RelationManagers\JoueursRelationManager as EffectifDuPresident;
use App\Filament\Organisateur\Resources\Equipes\EquipeResource;
use App\Filament\Organisateur\Resources\Equipes\Pages\ListEquipes;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Equipes\Effectif;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->president, RoleOrganisation::PresidentEquipe);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert]);
        $this->equipe = Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id, 'president_id' => $this->president->id]);
    });
});

function fermerLeTournoi(Tournoi $tournoi, StatutTournoi $statut = StatutTournoi::Termine): void
{
    dansOrganisation($tournoi->organisation, fn () => $tournoi->forceFill(['statut' => $statut])->save());
}

function ajouterUnJoueur(Equipe $equipe, User $par): void
{
    dansOrganisation($equipe->organisation, fn () => Effectif::ajouter($par, $equipe->fresh(), ['prenom' => 'Awa', 'nom' => 'Koné']));
}

test('tournoi ouvert ou en cours : le président modifie son effectif', function (StatutTournoi $statut) {
    fermerLeTournoi($this->tournoi, $statut);
    ajouterUnJoueur($this->equipe, $this->president);

    expect(dansOrganisation($this->organisation, fn () => $this->equipe->joueurs()->count()))->toBe(1);
})->with([StatutTournoi::Ouvert, StatutTournoi::EnCours]);

test('tournoi fermé : le président ne modifie plus, avec un message clair ; l\'organisation, si', function (StatutTournoi $statut) {
    fermerLeTournoi($this->tournoi, $statut);

    expect(fn () => ajouterUnJoueur($this->equipe, $this->president))
        ->toThrow(ValidationException::class, 'est fermé : les joueurs et les licences ne peuvent plus être modifiés');

    ajouterUnJoueur($this->equipe, $this->admin);
    expect(dansOrganisation($this->organisation, fn () => $this->equipe->joueurs()->count()))->toBe(1);

    entrerDansLEspaceEquipe($this->president, $this->organisation);
    Livewire::test(EffectifDuPresident::class, ['ownerRecord' => $this->equipe->fresh(), 'pageClass' => ViewEquipe::class])
        ->assertSee('Tournoi fermé : modifications impossibles.')
        ->assertTableActionHidden('ajouter')
        ->assertTableActionHidden('obtenirLicences');
})->with([StatutTournoi::Brouillon, StatutTournoi::Termine, StatutTournoi::Annule]);

test('demande exceptionnelle : envoyée par le président, accordée par l\'organisation pour une durée limitée', function () {
    fermerLeTournoi($this->tournoi);
    entrerDansLEspaceEquipe($this->president, $this->organisation);

    Livewire::test(ViewEquipe::class, ['record' => $this->equipe->ulid])
        ->callAction('demanderModification', ['motif' => 'court'])
        ->assertHasActionErrors(['motif']);

    Livewire::test(ViewEquipe::class, ['record' => $this->equipe->ulid])
        ->callAction('demanderModification', ['motif' => 'Corriger la date de naissance de mon gardien'])
        ->assertNotified('Demande envoyée : l’organisation l’étudie et vous répondra ici.');

    expect($this->equipe->fresh()->deverrouillage_demande_at)->not->toBeNull();

    entrerDansLEspace($this->admin, $this->organisation);
    expect(EquipeResource::getNavigationBadge())->toBe('1');

    Livewire::test(ListEquipes::class)->callTableAction('accorderModif', $this->equipe, ['jours' => 3]);

    $equipe = $this->equipe->fresh();
    expect($equipe->estDeverrouillee())->toBeTrue()
        ->and($equipe->deverrouillage_demande_at)->toBeNull();

    ajouterUnJoueur($equipe, $this->president);

    $this->travel(4)->days();
    expect(dansOrganisation($this->organisation, fn () => $equipe->fresh()->estVerrouillee()))->toBeTrue()
        ->and(fn () => ajouterUnJoueur($equipe, $this->president))->toThrow(ValidationException::class);
});

test('l\'organisation peut refuser la demande, avec une réponse montrée au président', function () {
    fermerLeTournoi($this->tournoi);
    dansOrganisation($this->organisation, fn () => Effectif::demanderDeverrouillage($this->president, $this->equipe, 'Ajouter un joueur arrivé en retard'));

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ListEquipes::class)
        ->mountTableAction('accorderModif', $this->equipe)
        ->setTableActionData(['reponse' => 'Le tournoi est terminé depuis un mois.'])
        ->callMountedTableAction(['refus' => true]);

    $equipe = $this->equipe->fresh();
    expect($equipe->estVerrouillee())->toBeTrue()
        ->and($equipe->deverrouillage_reponse)->toBe('Le tournoi est terminé depuis un mois.');

    entrerDansLEspaceEquipe($this->president, $this->organisation);
    Livewire::test(EffectifDuPresident::class, ['ownerRecord' => $equipe, 'pageClass' => ViewEquipe::class])
        ->assertSee('Dernière demande exceptionnelle : Le tournoi est terminé depuis un mois.');
});

test('une seule demande à la fois, et seulement quand l\'effectif est verrouillé', function () {
    expect(fn () => dansOrganisation($this->organisation, fn () => Effectif::demanderDeverrouillage($this->president, $this->equipe, 'Je voudrais changer un joueur')))
        ->toThrow(ValidationException::class, 'peut déjà être modifié');

    fermerLeTournoi($this->tournoi);
    dansOrganisation($this->organisation, fn () => Effectif::demanderDeverrouillage($this->president, $this->equipe->fresh(), 'Je voudrais changer un joueur'));

    expect(fn () => dansOrganisation($this->organisation, fn () => Effectif::demanderDeverrouillage($this->president, $this->equipe->fresh(), 'Encore une autre demande')))
        ->toThrow(ValidationException::class, 'Une demande est déjà en cours d’étude.');
});
