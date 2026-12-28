<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Rencontres\Pages\FeuilleDuMatch;
use App\Models\But;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\Classement;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->gestionnaire = User::factory()->create();
    $this->organisation = Organisation::factory()
        ->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->avecMembre($this->gestionnaire, RoleOrganisation::GestionnaireMatch)
        ->create(['statut' => StatutOrganisation::Active]);

    [$this->tournoi, $this->match] = dansOrganisation($this->organisation, function (): array {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);

        $match = $tournoi->rencontres()->orderBy('numero')->first();
        foreach ([$match->equipe_domicile_id, $match->equipe_exterieur_id] as $id) {
            Joueur::factory()->count(2)->create(['equipe_id' => $id]);
        }
        Resultats::demarrer($match);

        return [$tournoi, $match->fresh()];
    });

    $this->domicile = dansOrganisation($this->organisation, fn () => Joueur::query()->where('equipe_id', $this->match->equipe_domicile_id)->get());
    $this->exterieur = dansOrganisation($this->organisation, fn () => Joueur::query()->where('equipe_id', $this->match->equipe_exterieur_id)->get());
});

test('le score suit les buts, un contre son camp compte pour l\'adversaire', function () {
    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 12);
        FeuilleDeMatch::ajouterBut($this->match, $this->domicile[1]->id, 30, TypeBut::Penalty);
        FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 55, TypeBut::ContreSonCamp);
    });

    expect($this->match->fresh()->score())->toBe('2 – 1')
        ->and(dansOrganisation($this->organisation, fn () => $this->match->evenements()->where('type', 'but')->count()))->toBe(3);
});

test('un but se note même si l\'effectif est vide : le buteur est inconnu', function () {
    dansOrganisation($this->organisation, fn () => Joueur::query()->delete());
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(FeuilleDuMatch::class, ['record' => $this->match->ulid])
        ->callAction('but', ['joueur' => -$this->match->equipe_exterieur_id, 'type' => TypeBut::Normal->value])
        ->assertHasNoActionErrors()->assertSee('Buteur inconnu');

    expect($this->match->fresh()->score())->toBe('0 – 1')
        ->and(dansOrganisation($this->organisation, fn () => FeuilleDeMatch::meilleursButeurs($this->tournoi)))->toBeEmpty();
});

test('la même saisie reçue deux fois ne compte qu\'une fois', function () {
    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 12, uuid: 'b0b0b0b0-0000-4000-8000-000000000001');
        FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 12, uuid: 'b0b0b0b0-0000-4000-8000-000000000001');
    });

    expect($this->match->fresh()->score())->toBe('1 – 0');
});

test('seuls les joueurs actifs des deux équipes, et pas avant le coup d\'envoi', function () {
    $autre = dansOrganisation($this->organisation, fn () => Joueur::factory()->create());

    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterBut($this->match, $autre->id, 5)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Ce joueur ne fait partie d’aucune des deux équipes du match.');

    $avenir = dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()->where('statut', StatutRencontre::Planifie)->first());
    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterBut($avenir, $this->domicile[0]->id, 5)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Donnez d’abord le coup d’envoi');
});

test('cartons : un deuxième jaune suit un jaune, un joueur exclu n\'en reçoit plus', function () {
    $joueur = $this->exterieur[0];

    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->match, $joueur->id, 10, TypeCarton::DeuxiemeJaune)))
        ->toThrow(RegleTournoiEnfreinte::class, 'n’a pas encore de carton jaune');

    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->match, $joueur->id, 10, TypeCarton::Jaune, 'Tirage de maillot'));

    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->match, $joueur->id, 20, TypeCarton::Jaune)))
        ->toThrow(RegleTournoiEnfreinte::class, 'a déjà un carton jaune');

    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->match, $joueur->id, 60, TypeCarton::DeuxiemeJaune));

    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->match, $joueur->id, 70, TypeCarton::Rouge)))
        ->toThrow(RegleTournoiEnfreinte::class, 'est déjà exclu de ce match');
});

test('les cartons comptent au fair-play du classement selon le barème', function () {
    // Barème par défaut : jaune 1 point, rouge 3 points.
    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::ajouterCarton($this->match, $this->exterieur[0]->id, 10, TypeCarton::Jaune);
        FeuilleDeMatch::ajouterCarton($this->match, $this->exterieur[1]->id, 50, TypeCarton::Rouge);
    });

    $ligne = collect(dansOrganisation($this->organisation, fn () => Classement::dePoule($this->match->poule)))
        ->firstWhere(fn (array $ligne) => $ligne['equipe']->id === $this->match->equipe_exterieur_id);

    expect($ligne)->cartons_jaunes->toBe(1)->cartons_rouges->toBe(1)->fair_play->toBe(4);
});

test('une saisie annulée reste au journal mais ne compte plus ; motif exigé après le match', function () {
    $but = dansOrganisation($this->organisation, function (): But {
        $but = FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 12);
        FeuilleDeMatch::ajouterBut($this->match, $this->exterieur[0]->id, 40);
        Resultats::enregistrerScore($this->match->fresh(), 1, 1, true);

        return $but;
    });

    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::annuler($but)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Match terminé : indiquez le motif de la correction.');

    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::annuler($but, 'Hors-jeu signalé après coup'));

    expect($this->match->fresh()->score())->toBe('0 – 1')
        ->and(dansOrganisation($this->organisation, fn () => But::withoutGlobalScope('valide')->find($but->id)->motif_annulation))->toBe('Hors-jeu signalé après coup')
        ->and(dansOrganisation($this->organisation, fn () => $this->match->evenements()->where('type', 'correction')->value('motif')))->toBe('Hors-jeu signalé après coup');
});

test('avec des buts saisis, le score à la main doit leur correspondre', function () {
    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 12));

    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::enregistrerScore($this->match->fresh(), 2, 0, true)))
        ->toThrow(RegleTournoiEnfreinte::class, 'Le score suit la feuille de match (1 – 0)');

    expect(fn () => dansOrganisation($this->organisation, fn () => Resultats::remettreAVenir($this->match->fresh())))
        ->toThrow(RegleTournoiEnfreinte::class, 'annulez-les d’abord');
});

test('une feuille validée est verrouillée jusqu\'à sa réouverture motivée', function () {
    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 12);
        Resultats::enregistrerScore($this->match->fresh(), 1, 0, true);
        FeuilleDeMatch::valider($this->match->fresh(), 'RAS');
    });

    expect(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterCarton($this->match->fresh(), $this->domicile[0]->id, 80, TypeCarton::Jaune)))
        ->toThrow(RegleTournoiEnfreinte::class, 'La feuille de ce match est validée : rouvrez-la pour corriger.')
        ->and(fn () => dansOrganisation($this->organisation, fn () => FeuilleDeMatch::rouvrir($this->match->fresh(), 'non')))
        ->toThrow(RegleTournoiEnfreinte::class, 'Indiquez le motif de la réouverture.');

    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::rouvrir($this->match->fresh(), 'Carton oublié par l’arbitre');
        FeuilleDeMatch::ajouterCarton($this->match->fresh(), $this->domicile[0]->id, 80, TypeCarton::Jaune);
    });

    expect(dansOrganisation($this->organisation, fn () => $this->match->evenements()->pluck('type')->all()))
        ->toContain('validation', 'reouverture', 'carton');
});

test('un joueur inscrit sur une feuille n\'est plus supprimé mais désactivé', function () {
    $joueur = $this->domicile[0];
    dansOrganisation($this->organisation, fn () => FeuilleDeMatch::ajouterBut($this->match, $joueur->id, 12));

    expect(dansOrganisation($this->organisation, fn () => $joueur->fresh()->aUnHistorique()))->toBeTrue();
});

test('le gestionnaire saisit depuis la page, seule l\'administration valide', function () {
    entrerDansLEspace($this->gestionnaire, $this->organisation);

    Livewire::test(FeuilleDuMatch::class, ['record' => $this->match->ulid])
        ->callAction('but', ['joueur' => $this->domicile[0]->id, 'type' => TypeBut::Normal->value, 'minute' => 17])
        ->assertNotified('But enregistré.')
        ->assertSee('17’ · But · '.$this->domicile[0]->nomComplet())
        ->callAction('fin')
        ->assertNotified('Fin du match.')
        ->assertActionHidden('valider');

    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(FeuilleDuMatch::class, ['record' => $this->match->ulid])
        ->callAction('valider', ['rapport' => 'Match correct.'])
        ->assertNotified('Feuille validée.')
        ->assertActionHidden('but');

    expect($this->match->fresh())->score()->toBe('1 – 0')->feuille_validee_at->not->toBeNull();
});

test('les meilleurs buteurs s\'affichent sur le site public', function () {
    dansOrganisation($this->organisation, function (): void {
        FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 12);
        FeuilleDeMatch::ajouterBut($this->match, $this->domicile[0]->id, 50);
    });

    $this->get('http://'.$this->organisation->slug.'.'.config('app.domaine').'/tournois/'.$this->tournoi->slug)
        ->assertSee('Meilleurs buteurs')
        ->assertSee($this->domicile[0]->nomComplet().'</a> (', false)
        ->assertSee('2 buts');
});
