<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Events\RencontreMiseAJour;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);

    [$this->tournoi, $this->match, $this->joueur] = dansOrganisation($this->organisation, function (): array {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);

        $match = $tournoi->rencontres()->orderBy('numero')->first();
        $joueur = Joueur::factory()->create(['equipe_id' => $match->equipe_domicile_id]);

        return [$tournoi, $match, $joueur];
    });
});

test('chaque but d\'un match publié part en direct sur le canal du tournoi', function () {
    Event::fake([RencontreMiseAJour::class]);

    dansOrganisation($this->organisation, function (): void {
        Resultats::demarrer($this->match);
        FeuilleDeMatch::ajouterBut($this->match->fresh(), $this->joueur->id, 12);
    });

    Event::assertDispatched(RencontreMiseAJour::class, function (RencontreMiseAJour $evenement): bool {
        return $evenement->broadcastWith() === ['rencontre' => $this->match->ulid, 'score' => '1 – 0', 'etat' => 'En cours', 'en_direct' => true]
            && $evenement->broadcastOn()[0]->name === 'tournoi.'.$this->tournoi->id;
    });
});

test('un match non publié ou une colonne invisible ne part pas', function () {
    Event::fake([RencontreMiseAJour::class]);

    dansOrganisation($this->organisation, function (): void {
        $this->match->forceFill(['est_publie' => false])->saveQuietly();
        Resultats::demarrer($this->match->fresh());

        $autre = Rencontre::query()->whereKeyNot($this->match->id)->first();
        $autre->forceFill(['numero' => 'M999'])->save();
    });

    Event::assertNotDispatched(RencontreMiseAJour::class);
});

test('une panne du direct n\'empêche pas d\'enregistrer le score', function () {
    Broadcast::extend('en-panne', fn () => new class extends Broadcaster
    {
        public function auth($request) {}

        public function validAuthenticationResponse($request, $result) {}

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new RuntimeException('Serveur de direct injoignable');
        }
    });
    config(['broadcasting.connections.en-panne' => ['driver' => 'en-panne'], 'broadcasting.default' => 'en-panne']);

    dansOrganisation($this->organisation, function (): void {
        Resultats::demarrer($this->match);
        FeuilleDeMatch::ajouterBut($this->match->fresh(), $this->joueur->id, 12);
    });

    expect($this->match->fresh()->score())->toBe('1 – 0');
});

test('la page publique d\'un tournoi en cours écoute le direct', function () {
    $this->get('http://toumodi.'.config('app.domaine').'/tournois/'.$this->tournoi->slug)->assertOk()
        ->assertSee('data-direct-tournoi="'.$this->tournoi->id.'"', false)
        ->assertSee('data-score="'.$this->match->ulid.'"', false)
        ->assertSee('direct', false);
});
