<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Models\Billet;
use App\Models\Forfait;
use App\Models\JournalAction;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Billetterie\Billetterie;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->travelTo(now()->startOfSecond());
    $this->agent = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->agent, RoleOrganisation::Controleur)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->dans = fn (callable $action): mixed => dansOrganisation($this->organisation, $action);
    $this->vendre = fn (StatutTournoi $statut, array $noms) => ($this->dans)(function () use ($statut, $noms): void {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]);
        $offre = OffreBillet::query()->create(['tournoi_id' => $tournoi->id, 'libelle' => 'Tribune', 'prix' => 0]);
        Billetterie::commander($offre->fresh(), User::factory()->create(), count($noms), $noms);
        $tournoi->forceFill(['statut' => $statut])->saveQuietly();
    });
    ($this->vendre)(StatutTournoi::EnCours, ['Awa Koné', 'Yao Kouassi']);
    $this->billet = fn (string $nom): Billet => ($this->dans)(fn () => Billet::query()->where('titulaire', $nom)->sole());
    $this->url = 'http://'.config('app.domaine').'/organisateur/toumodi/controle-sans-connexion';
    $this->liste = fn (User $agent): array => $this->actingAs($agent)->getJson($this->url.'/liste')->assertOk()->json();
    $this->envoyer = fn (array $liste, array $entrees) => $this->postJson($this->url.'/entrees', ['emise_at' => $liste['emise_at'], 'signature' => $liste['signature'], 'entrees' => $entrees]);
});

test('la liste donne les billets des tournois en cours, sans leurs codes secrets', function () {
    ($this->vendre)(StatutTournoi::Termine, ['Ancien Billet']);
    $billet = ($this->billet)('Awa Koné');
    $reponse = $this->actingAs($this->agent)->getJson($this->url.'/liste')->assertOk()->assertDontSee($billet->code)->assertDontSee('Ancien Billet');

    expect($reponse->headers->get('Cache-Control'))->toContain('no-store')
        ->and($reponse->json('billets'))->toHaveCount(2)
        ->and($reponse->json('billets.0'))->toMatchArray(['n' => $billet->numero, 'c' => hash('sha256', $billet->code), 't' => 'Awa Koné', 's' => 'valide']);
    $this->get($this->url)->assertOk()->assertSee('Contrôle sans connexion')->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
});

test('une entrée faite sans connexion garde son heure et peut être renvoyée sans effet', function () {
    $liste = ($this->liste)($this->agent);
    $billet = ($this->billet)('Awa Koné');
    $entree = ['numero' => $billet->numero, 'a' => $liste['emise_at'] + 600, 'hors_ligne' => true];
    $this->travel(2)->hours();

    ($this->envoyer)($liste, [$entree])->assertOk()->assertJsonPath('resultats.0.etat', 'ok');
    ($this->envoyer)($liste, [$entree])->assertOk()->assertJsonPath('resultats.0.etat', 'ok');
    expect($billet->fresh()->statut)->toBe('utilise')->and($billet->fresh()->utilise_at->getTimestamp())->toBe($liste['emise_at'] + 600)
        ->and($billet->fresh()->controle_par)->toBe($this->agent->id)
        ->and(($this->dans)(fn () => JournalAction::query()->where('action', 'billetterie')->count()))->toBe(0);
});

test('l’heure envoyée ne peut être ni avant la liste ni dans le futur', function () {
    $liste = ($this->liste)($this->agent);
    $this->travel(1)->hours();
    ($this->envoyer)($liste, [['numero' => ($this->billet)('Awa Koné')->numero, 'a' => 5, 'hors_ligne' => true], ['numero' => ($this->billet)('Yao Kouassi')->numero, 'a' => $liste['emise_at'] + 999999, 'hors_ligne' => true]])->assertOk();

    expect(($this->billet)('Awa Koné')->utilise_at->getTimestamp())->toBe($liste['emise_at'])->and(($this->billet)('Yao Kouassi')->utilise_at->getTimestamp())->toBe(now()->getTimestamp());
});

test('un billet passé à deux entrées est signalé une fois à l’organisation', function () {
    $liste = ($this->liste)($this->agent);
    $billet = ($this->billet)('Awa Koné');
    $autre = User::factory()->create();
    $this->organisation->ajouterMembre($autre, RoleOrganisation::Controleur);
    ($this->dans)(fn () => Billetterie::valider($billet, $autre));
    $entree = ['numero' => $billet->numero, 'a' => $liste['emise_at'] + 60, 'hors_ligne' => true];
    $this->travel(5)->minutes();

    // Avec du réseau, le contrôleur le refuse sur place : rien à signaler.
    ($this->envoyer)($liste, [[...$entree, 'hors_ligne' => false], ['numero' => 'B-ZZZZZZ', 'a' => 1, 'hors_ligne' => true]])->assertJsonPath('resultats.0.etat', 'refuse')->assertJsonPath('resultats.1.etat', 'inconnu');
    expect(($this->dans)(fn () => JournalAction::query()->where('details', 'like', '%'.$billet->numero.'%')->count()))->toBe(0);

    ($this->envoyer)($liste, [$entree])->assertJsonPath('resultats.0.etat', 'refuse');
    ($this->envoyer)($liste, [$entree]);
    expect(($this->dans)(fn () => JournalAction::query()->where('details', 'like', '%'.$billet->numero.' accepté sans connexion%')->count()))->toBe(1)
        ->and($billet->fresh()->controle_par)->toBe($autre->id);
});

test('une liste modifiée, d’un autre contrôleur ou trop ancienne est refusée', function () {
    $liste = ($this->liste)($this->agent);
    $entrees = [['numero' => ($this->billet)('Awa Koné')->numero, 'a' => $liste['emise_at'], 'hors_ligne' => true]];
    ($this->envoyer)([...$liste, 'emise_at' => $liste['emise_at'] - 1], $entrees)->assertUnprocessable();

    $autre = User::factory()->create();
    $this->organisation->ajouterMembre($autre, RoleOrganisation::Controleur);
    $this->actingAs($autre);
    ($this->envoyer)($liste, $entrees)->assertUnprocessable();

    $this->actingAs($this->agent)->travel(8)->days();
    ($this->envoyer)($liste, $entrees)->assertUnprocessable();
    expect(($this->billet)('Awa Koné')->statut)->toBe('valide');
});

test('la page et la liste sont réservées aux contrôleurs de l’organisation qui a la billetterie', function () {
    $this->getJson($this->url.'/liste')->assertUnauthorized();
    $this->get($this->url)->assertRedirect();

    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);
    foreach ([$gestionnaire, User::factory()->create()] as $refuse) {
        $this->actingAs($refuse)->get($this->url)->assertForbidden();
        $this->actingAs($refuse)->getJson($this->url.'/liste')->assertForbidden();
        $this->actingAs($refuse)->postJson($this->url.'/entrees', [])->assertForbidden();
    }

    $forfait = Forfait::query()->create(['slug' => 'sans-billets', 'nom' => 'Sans billets', 'fonctions' => [Fonction::Licences->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();
    $this->actingAs($this->agent)->getJson($this->url.'/liste')->assertForbidden();
});
