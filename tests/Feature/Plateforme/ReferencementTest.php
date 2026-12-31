<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\TypeAvantage;
use App\Filament\Plateforme\Pages\Reglages;
use App\Models\CodePromo;
use App\Models\Equipe;
use App\Models\OffrePartenaire;
use App\Models\Organisation;
use App\Models\Reglage;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->base = 'http://'.config('app.domaine');
    $this->site = 'http://toumodi.'.config('app.domaine');
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire = User::factory()->avecDoubleAuthentification()->create(), RoleOrganisation::Proprietaire)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'nom' => 'Mondialito de Toumodi', 'ville' => 'Toumodi']);
});

/**
 * @return list<array<string, mixed>>
 */
function donneesStructurees(string $page): array
{
    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $page, $trouve);

    return json_decode($trouve[1] ?? '', true, flags: JSON_THROW_ON_ERROR)['@graph'];
}

test('chaque page du plan de la plateforme s’ouvre, avec son titre, sa description et son adresse', function () {
    OffrePartenaire::query()->create(['partenaire' => 'Maillots Express', 'titre' => '10 % sur les maillots', 'code' => 'FOOT10', 'sur_le_site' => true]);
    $plan = simplexml_load_string($this->get($this->base.'/sitemap.xml')->assertOk()->getContent());
    $adresses = [];
    $titres = [];

    foreach ($plan->url as $page) {
        $adresses[] = $adresse = (string) $page->loc;
        $contenu = $this->get($adresse)->assertOk()->assertSee('<link rel="canonical" href="'.rtrim($adresse, '/'), false)->assertSee('og:description', false)->assertSee('speculationrules', false)->getContent();
        preg_match('#<title>(.*?)</title>#', $contenu, $titre);
        $titres[] = $titre[1];
        expect(substr_count($contenu, '<h1'))->toBe(1);

        // Aucun lien interne cassé.
        preg_match_all('#href="(/[^"\#?]*)#', $contenu, $liens);
        foreach (array_unique($liens[1]) as $lien) {
            expect($this->get($this->base.$lien)->status())->toBeLessThan(400);
        }
    }

    expect($adresses)->toContain($this->base.'/organiser-un-tournoi/affiches-de-match', $this->base.'/partenaires')
        ->and(array_unique($titres))->toHaveCount(count($titres));
    $this->get($this->base.'/organiser-un-tournoi/inconnu')->assertNotFound();
});

test('un tournoi et un match se présentent aux moteurs, sans qu’un nom puisse sortir de la balise', function () {
    [$tournoi, $match] = dansOrganisation($this->organisation, function (): array {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours, 'nom' => 'Coupe </script><script>alert(1)</script>', 'slug' => 'coupe', 'date_debut' => '2027-01-10', 'lieu' => null]);
        [$a, $b] = Equipe::factory()->count(2)->create(['tournoi_id' => $tournoi->id]);

        return [$tournoi, Rencontre::factory()->create(['tournoi_id' => $tournoi->id, 'equipe_domicile_id' => $a->id, 'equipe_exterieur_id' => $b->id, 'date_heure' => '2027-01-11 16:00', 'est_publie' => true])];
    });

    $page = $this->get($this->site.'/tournois/coupe')->assertOk()->assertDontSee('<script>alert(1)', false)->getContent();
    [$evenement, $fil] = donneesStructurees($page);
    expect($evenement)->toMatchArray(['@type' => 'SportsEvent', 'name' => $tournoi->nom, 'startDate' => '2027-01-10'])
        ->and($evenement['location']['name'])->toBe('Toumodi')
        ->and($fil['itemListElement'])->toHaveCount(2)
        ->and(substr_count($page, 'og:title'))->toBe(1);

    $page = $this->get($this->site.'/tournois/coupe/matchs/'.$match->ulid)->assertOk()->getContent();
    expect(donneesStructurees($page)[0]['homeTeam']['name'])->toBe($match->equipeDomicile()->withoutGlobalScopes()->first()->nom)
        ->and(substr_count($page, '"og:title"'))->toBe(1)->and(substr_count($page, '"og:image"'))->toBeLessThanOrEqual(1);
});

test('un tournoi sans date n’est pas annoncé comme un événement', function () {
    dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'slug' => 'coupe', 'date_debut' => null, 'date_fin' => null]));

    expect(array_column(donneesStructurees($this->get($this->site.'/tournois/coupe')->assertOk()->getContent()), '@type'))->toBe(['BreadcrumbList']);
});

test('l’accueil annonce la promotion et les partenaires, jamais leur code', function () {
    $this->get($this->base.'/partenaires')->assertNotFound();
    CodePromo::query()->create(['code' => 'RENTREE', 'titre' => 'Offre de rentrée', 'type' => TypeAvantage::Mois, 'valeur' => 1, 'est_actif' => true, 'est_public' => true]);
    OffrePartenaire::query()->create(['partenaire' => 'Maillots Express', 'titre' => '10 % sur les maillots', 'code' => 'FOOT10', 'sur_le_site' => true]);
    OffrePartenaire::query()->create(['partenaire' => 'Discret', 'titre' => 'Offre réservée']);

    $this->get($this->base.'/')->assertOk()->assertSee('Offre de rentrée')->assertSee('RENTREE')->assertSee('Maillots Express')->assertDontSee('Discret');
    $this->get($this->base.'/partenaires')->assertOk()->assertSee('10 % sur les maillots')->assertDontSee('FOOT10')->assertDontSee('Offre réservée');
});

test('une recherche n’est pas indexée, et le code de Google se règle dans la console', function () {
    $this->get($this->base.'/?q=coupe')->assertSee('noindex, follow', false);
    $this->get($this->base.'/')->assertDontSee('noindex', false)->assertDontSee('google-site-verification', false);

    $this->actingAs(User::factory()->superAdmin()->create());
    Filament::setCurrentPanel('plateforme');
    Livewire::test(Reglages::class)->fillForm(['referencement' => ['google' => '<meta name="x">']])->call('enregistrer')->assertHasFormErrors(['referencement.google']);
    Livewire::test(Reglages::class)->fillForm(['referencement' => ['google' => 'abc_DEF-123']])->call('enregistrer')->assertHasNoFormErrors();

    expect(Reglage::lire('referencement')['google'])->toBe('abc_DEF-123');
    $this->get($this->base.'/')->assertSee('<meta name="google-site-verification" content="abc_DEF-123">', false);
});

test('le menu de gestion change de page sans tout recharger, sauf là où il le faut', function () {
    $page = $this->actingAs($this->proprietaire)->get($this->base.'/organisateur/toumodi')->assertOk()->getContent();
    preg_match_all('#<a\b[^>]*>#', $page, $liens);
    $rapide = fn (string $fin): ?bool => ($lien = collect($liens[0])->first(fn (string $lien): bool => (bool) preg_match('#href="[^"]*'.preg_quote($fin, '#').'"#', $lien))) ? str_contains($lien, 'wire:navigate') : null;

    // Le contrôle des entrées a besoin de la caméra, donnée à sa page seulement.
    expect($rapide('/organisateur/toumodi/tournois'))->toBeTrue()->and($rapide('/organisateur/toumodi/controle'))->toBeFalse();
});
