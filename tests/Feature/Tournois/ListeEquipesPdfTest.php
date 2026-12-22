<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\ListeEquipesPdf;

beforeEach(function () {
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->president = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->president, RoleOrganisation::PresidentEquipe);

    dansOrganisation($this->organisation, function (): void {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert]);
        $this->inscrite = Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id, 'nom' => 'Zèbres FC']);
        Joueur::factory()->count(2)->create(['equipe_id' => $this->inscrite->id]);
        $this->aValider = Equipe::factory()->create(['tournoi_id' => $this->tournoi->id, 'nom' => 'Aigles FC']);
    });
});

test('les équipes inscrites passent avant celles à valider, sans donnée privée', function () {
    $lignes = dansOrganisation($this->organisation, fn () => app(ListeEquipesPdf::class)->lignes($this->tournoi));

    expect($lignes->pluck('nom')->all())->toBe(['Zèbres FC', 'Aigles FC'])
        ->and($lignes->first()['joueurs'])->toBe(2)
        ->and($lignes->first())->not->toHaveKey('telephone');
});

test('le staff ouvre la liste en PDF ; un président ne l\'ouvre pas', function () {
    $url = route('tournoi.equipes.pdf', ['organisation' => $this->organisation, 'tournoi' => $this->tournoi->ulid]);

    $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->president)->get($url)->assertForbidden();
});
