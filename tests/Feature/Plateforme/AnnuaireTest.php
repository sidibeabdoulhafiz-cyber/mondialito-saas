<?php

use App\Enums\Fonction;
use App\Enums\StatutTournoi;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\Tournoi;

function tournoiPublic(Organisation $organisation, string $nom, StatutTournoi $statut = StatutTournoi::Ouvert): Tournoi
{
    return dansOrganisation($organisation, fn () => Tournoi::factory()->create(['nom' => $nom, 'statut' => $statut, 'lieu' => 'Stade municipal']));
}

test('l\'annuaire réunit les tournois publics de toutes les organisations actives', function () {
    $toumodi = Organisation::factory()->create(['slug' => 'toumodi', 'ville' => 'Toumodi']);
    tournoiPublic($toumodi, 'Coupe des quartiers');
    tournoiPublic($toumodi, 'Coupe secrète', StatutTournoi::Brouillon);
    tournoiPublic(Organisation::factory()->create(['ville' => 'Bouaké']), 'Challenge de Bouaké', StatutTournoi::EnCours);
    tournoiPublic(Organisation::factory()->enAttente()->create(), 'Pas encore validé');
    tournoiPublic(Organisation::factory()->suspendue()->create(), 'Suspendu');
    tournoiPublic(Organisation::factory()->create(['dans_annuaire' => false]), 'Discret');

    $this->get('http://localhost/')->assertOk()->assertSeeInOrder(['Challenge de Bouaké', 'Coupe des quartiers'])
        ->assertSee('toumodi.localhost/tournois/coupe-des-quartiers')
        ->assertDontSee('Coupe secrète')->assertDontSee('Pas encore validé')->assertDontSee('Suspendu')->assertDontSee('Discret');
    $this->get('http://localhost/?q=toumodi')->assertSee('Coupe des quartiers')->assertDontSee('Challenge de Bouaké');
    $this->get('http://localhost/?etat=en-cours')->assertSee('Challenge de Bouaké')->assertDontSee('Coupe des quartiers');
});

test('le mode TV montre le tournoi, seulement avec le bon forfait', function () {
    $organisation = Organisation::factory()->create(['slug' => 'toumodi']);
    $tournoi = tournoiPublic($organisation, 'Coupe des quartiers', StatutTournoi::EnCours);
    $adresse = 'http://toumodi.localhost/tournois/'.$tournoi->slug.'/tv';

    $this->get($adresse)->assertOk()->assertSee('Coupe des quartiers')->assertSee('data-ecran', false);

    $forfait = Forfait::query()->create(['slug' => 'mini', 'nom' => 'Mini', 'prix' => 0, 'ordre' => 9, 'fonctions' => [Fonction::PagePublique->value]]);
    $organisation->forceFill(['forfait_id' => $forfait->id])->save();
    $this->get($adresse)->assertNotFound();
});

test('un brouillon n\'a pas de mode TV', function () {
    $organisation = Organisation::factory()->create(['slug' => 'toumodi']);
    $tournoi = tournoiPublic($organisation, 'Secret', StatutTournoi::Brouillon);

    $this->get('http://toumodi.localhost/tournois/'.$tournoi->slug.'/tv')->assertNotFound();
});

test('l\'accueil de la plateforme s\'adresse aux organisateurs et ne montre que les forfaits visibles', function () {
    [$visible, $cache] = Forfait::query()->orderBy('ordre')->take(2)->get()->all();
    $visible->update(['nom' => 'Forfait affiché', 'est_visible' => true]);
    $cache->update(['nom' => 'Forfait caché', 'est_visible' => false]);

    $this->get('/')->assertOk()->assertSee('Vous organisez un tournoi')->assertSee('Forfait affiché')->assertDontSee('Forfait caché');
});
