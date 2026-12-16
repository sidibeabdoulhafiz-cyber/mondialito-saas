<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\TypeCarton;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->controleur = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->controleur, RoleOrganisation::Controleur);

    $this->rencontre = dansOrganisation($this->organisation, function () {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);
        $rencontre = $tournoi->rencontres()->orderBy('id')->first();
        $joueur = Joueur::factory()->create(['equipe_id' => $rencontre->equipe_domicile_id, 'numero' => 9]);
        Joueur::factory()->count(3)->create(['equipe_id' => $rencontre->equipe_exterieur_id]);
        Resultats::demarrer($rencontre);
        FeuilleDeMatch::ajouterBut($rencontre->fresh(), $joueur->id, 12);
        FeuilleDeMatch::ajouterCarton($rencontre->fresh(), $joueur->id, 40, TypeCarton::Jaune, 'Contestation');
        FeuilleDeMatch::incident($rencontre->fresh(), 'Coupure de courant', 55);

        return $rencontre->fresh();
    });
});

function urlDeLaFeuille($test): string
{
    return route('rencontre.feuille.pdf', ['organisation' => $test->organisation, 'rencontre' => $test->rencontre]);
}

test('l\'organisation télécharge la feuille de match en PDF de trois pages', function () {
    $reponse = $this->actingAs($this->admin)->get(urlDeLaFeuille($this).'?telecharger=1');
    $affiche = dansOrganisation($this->organisation, fn () => $this->rencontre->equipeDomicile->nom.' - '.$this->rencontre->equipeExterieur->nom);

    $reponse->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="feuille-de-match-'.Str::slug($this->rencontre->numero).'-'
            .Str::slug($affiche).'.pdf"');

    expect($reponse->getContent())->toStartWith('%PDF-1.4')
        ->and(substr_count($reponse->getContent(), '/Type /Page '))->toBe(3);
});

test('seuls ceux qui gèrent les matchs de l\'organisation y ont accès', function () {
    $this->actingAs($this->controleur)->get(urlDeLaFeuille($this))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(urlDeLaFeuille($this))->assertForbidden();

    auth()->logout();
    $this->get(urlDeLaFeuille($this))->assertRedirect(route('filament.organisateur.auth.login'));
});

test('un match d\'une autre organisation est introuvable', function () {
    $autre = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::Active]);

    $this->actingAs($this->admin)
        ->get(route('rencontre.feuille.pdf', ['organisation' => $autre, 'rencontre' => $this->rencontre]))
        ->assertNotFound();
});
