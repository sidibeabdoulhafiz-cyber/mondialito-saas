<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->organisation = Organisation::factory()->avecMembre(User::factory()->create(), RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');
});

test('les pages publiques se parcourent au clavier et annoncent leurs erreurs', function () {
    foreach ([$this->site.'/', 'http://'.config('app.domaine').'/'] as $adresse) {
        $this->get($adresse)->assertOk()->assertSee('href="#contenu"', false)->assertSee('id="contenu"', false);
    }

    $this->from($this->site.'/contact')->followingRedirects()->post($this->site.'/contact', ['nom' => 'Awa', 'email' => 'faux', 'sujet' => 'Bonjour', 'message' => 'Un message assez long.'])
        ->assertSee('aria-describedby="erreur-email"', false)->assertSee('id="erreur-email"', false)->assertDontSee('id="erreur-nom"', false);
});

test('la page d’un tournoi explique le classement et ne relit pas le tournoi pour chaque poule', function () {
    $tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]);

        foreach (['A', 'B', 'C'] as $i => $lettre) {
            $poule = Poule::factory()->create(['tournoi_id' => $tournoi->id, 'nom' => 'Poule '.$lettre]);
            $equipes = Equipe::factory()->count(2)->create(['tournoi_id' => $tournoi->id, 'poule_id' => $poule->id, 'statut' => StatutEquipe::Inscrite]);
            Rencontre::factory()->create(['tournoi_id' => $tournoi->id, 'poule_id' => $poule->id, 'equipe_domicile_id' => $equipes[0]->id, 'equipe_exterieur_id' => $equipes[1]->id,
                'statut' => StatutRencontre::Termine, 'score_domicile' => 2, 'score_exterieur' => 1]);
        }

        return $tournoi;
    });

    $lectures = 0;
    DB::listen(function ($requete) use (&$lectures): void {
        $lectures += str_starts_with($requete->sql, 'select * from "tournois"') ? 1 : 0;
    });
    $this->get($this->site.'/tournois/'.$tournoi->slug)->assertOk()->assertSee('Pourquoi ce classement ?')->assertSee('<th scope="col">', false);

    expect($lectures)->toBeLessThanOrEqual(2);
});
