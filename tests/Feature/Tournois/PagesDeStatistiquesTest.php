<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutEquipe;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Filament\Organisateur\Tenancy\ProfilOrganisation;
use App\Models\Actualite;
use App\Models\But;
use App\Models\Carton;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Livewire\Livewire;

beforeEach(function () {
    // Rubrique fermée par défaut : ouverte ici pour vérifier qu'elle marche encore.
    config(['app.actualites' => true]);
    Mail::fake();
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');

    dansOrganisation($this->organisation, function () {
        $this->tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours, 'nom' => 'Coupe du quartier']);
        [$this->lions, $this->aigles] = collect(['Lions', 'Aigles'])->map(fn (string $nom) => Equipe::factory()
            ->create(['tournoi_id' => $this->tournoi->id, 'nom' => $nom, 'statut' => StatutEquipe::Inscrite]))->all();
        $this->match = Rencontre::factory()->create(['tournoi_id' => $this->tournoi->id, 'equipe_domicile_id' => $this->lions->id, 'equipe_exterieur_id' => $this->aigles->id])
            ->forceFill(['statut' => StatutRencontre::Termine, 'score_domicile' => 2, 'score_exterieur' => 1, 'est_publie' => true]);
        $this->match->save();
        $awa = Joueur::factory()->create(['equipe_id' => $this->lions->id, 'prenom' => 'Awa', 'nom' => 'Zokora']);
        $koffi = Joueur::factory()->create(['equipe_id' => $this->aigles->id, 'prenom' => 'Koffi', 'nom' => 'Yao']);
        But::factory()->count(2)->sequence(['minute' => 12], ['minute' => 40])->create(['rencontre_id' => $this->match->id, 'joueur_id' => $awa->id]);
        But::factory()->create(['rencontre_id' => $this->match->id, 'joueur_id' => $awa->id, 'type' => TypeBut::ContreSonCamp, 'minute' => 80]);
        Carton::factory()->create(['rencontre_id' => $this->match->id, 'joueur_id' => $koffi->id, 'type' => TypeCarton::Rouge, 'minute' => 55]);
    });
});

test('la page d’un match montre le score, les buteurs et les cartons', function () {
    $adresse = '/tournois/'.$this->tournoi->slug.'/matchs/'.$this->match->ulid;
    $this->get($this->site.'/tournois/'.$this->tournoi->slug)->assertOk()->assertSee('href="'.$adresse.'"', false);
    $this->get($this->site.$adresse)->assertOk()
        ->assertSee('Lions – Aigles')->assertSee('2 – 1')->assertSee("Awa Zokora 12', 40'")->assertSee('(csc)')->assertSee('Koffi Yao 55')
        ->assertSee('resume.pdf')->assertSee('og:image');
});

test('un match non publié, d’un autre tournoi ou d’une autre organisation reste introuvable', function () {
    $autre = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]));
    $this->get($this->site.'/tournois/'.$autre->slug.'/matchs/'.$this->match->ulid)->assertNotFound();

    Organisation::factory()->create(['statut' => StatutOrganisation::Active, 'slug' => 'bouake']);
    $this->get('http://bouake.'.config('app.domaine').'/tournois/'.$this->tournoi->slug.'/matchs/'.$this->match->ulid)->assertNotFound();

    dansOrganisation($this->organisation, fn () => $this->match->forceFill(['est_publie' => false])->save());
    $this->get($this->site.'/tournois/'.$this->tournoi->slug.'/matchs/'.$this->match->ulid)->assertNotFound();
});

test('les statistiques du tournoi donnent buts, attaques, défenses et discipline', function () {
    $this->get($this->site.'/tournois/'.$this->tournoi->slug.'/statistiques')->assertOk()
        ->assertViewHas('chiffres', ['matchs' => 1, 'buts' => 3, 'moyenne' => 3.0, 'jaunes' => 0, 'rouges' => 1, 'contre_son_camp' => 1, 'sans_buteur' => 0])
        ->assertViewHas('attaques', fn ($lignes) => $lignes->first()['equipe']->is($this->lions))
        ->assertViewHas('defenses', fn ($lignes) => $lignes->first()['equipe']->is($this->lions))
        ->assertViewHas('discipline', fn ($lignes) => $lignes->sole()['equipe']->is($this->aigles))
        ->assertSee('Buts contre son camp');
});

test('un forfait ne compte pas comme des buts marqués', function () {
    dansOrganisation($this->organisation, fn () => Rencontre::factory()->create(['tournoi_id' => $this->tournoi->id, 'equipe_domicile_id' => $this->aigles->id, 'equipe_exterieur_id' => $this->lions->id])
        ->forceFill(['statut' => StatutRencontre::Termine, 'score_domicile' => 3, 'score_exterieur' => 0, 'forfait' => 'exterieur', 'est_publie' => true])->save());
    $this->get($this->site.'/tournois/'.$this->tournoi->slug.'/statistiques')
        ->assertViewHas('chiffres', fn (array $chiffres): bool => $chiffres['matchs'] === 2 && $chiffres['buts'] === 3 && $chiffres['moyenne'] === 3.0);
});

test('on cherche un joueur ou une équipe des tournois publics de l’organisation seulement', function () {
    $this->get($this->site.'/statistiques?q=awa+zok')->assertOk()->assertSee('Awa Zokora')->assertDontSee('Koffi Yao');
    $this->get($this->site.'/statistiques?voir=equipes')->assertSee('Lions')->assertSee('/clubs/');
    $this->get($this->site.'/statistiques?voir=presidents')->assertOk();
    $this->get($this->site.'/statistiques?voir=entraineurs')->assertOk();

    Organisation::factory()->create(['statut' => StatutOrganisation::Active, 'slug' => 'bouake']);
    $this->get('http://bouake.'.config('app.domaine').'/statistiques?q=zokora')->assertOk()->assertDontSee('Awa Zokora');

    dansOrganisation($this->organisation, fn () => $this->tournoi->forceFill(['statut' => StatutTournoi::Brouillon])->saveQuietly());
    $this->get($this->site.'/statistiques?q=zokora')->assertDontSee('Awa Zokora');
});

test('les actualités ont leurs sujets, une recherche et un flux', function () {
    dansOrganisation($this->organisation, function () {
        Actualite::query()->create(['titre' => 'La finale approche', 'contenu' => 'Texte', 'mots_cles' => 'Finale 2027, Lions']);
        Actualite::query()->create(['titre' => 'Les billets & places', 'contenu' => 'Texte']);
        Actualite::query()->create(['titre' => 'Encore secret', 'contenu' => 'Texte', 'est_publie' => false, 'mots_cles' => 'Secret']);
    });

    $this->get($this->site.'/actualites/la-finale-approche')->assertSee('href="/actualites/sujet/finale-2027"', false);
    $this->get($this->site.'/actualites/sujet/finale-2027')->assertOk()->assertSee('Finale 2027')->assertSee('La finale approche')->assertDontSee('Les billets');
    $this->get($this->site.'/actualites/sujet/secret')->assertNotFound();
    $this->get($this->site.'/actualites?q=billets')->assertSee('Les billets')->assertDontSee('La finale approche');

    $flux = $this->get($this->site.'/actualites/flux.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')->getContent();
    expect(collect(simplexml_load_string($flux)->xpath('//item/title'))->map(fn ($titre) => (string) $titre)->all())->toEqualCanonicalizing(['La finale approche', 'Les billets & places']);
});

test('le plan du site liste les pages publiques de l’organisation', function () {
    dansOrganisation($this->organisation, function () {
        Tournoi::factory()->create(['statut' => StatutTournoi::Brouillon, 'nom' => 'Tournoi caché']);
        Actualite::query()->create(['titre' => 'La finale approche', 'contenu' => 'Texte', 'mots_cles' => 'Lions']);
        Vote::query()->create(['titre' => 'Meilleur joueur', 'est_publie' => true]);
    });

    $plan = simplexml_load_string($this->get($this->site.'/sitemap.xml')->assertOk()->getContent());
    $lues = [];
    foreach ($plan->url as $page) {
        $lues[] = (string) $page->loc;
    }

    expect($lues)->toContain($this->site.'/tournois/'.$this->tournoi->slug, $this->site.'/actualites/sujet/lions', $this->site.'/votes/meilleur-joueur')
        ->and(implode(' ', $lues))->not->toContain('cache');

    foreach ($lues as $adresse) {
        $this->get($adresse)->assertOk();
    }
});

test('les robots sont tenus à l’écart hors production, et des pages privées en production', function () {
    $this->get($this->site.'/robots.txt')->assertOk()->assertSee("Disallow: /\n", false);
    app()->detectEnvironment(fn () => 'production');
    $this->get($this->site.'/robots.txt')->assertSee('Allow: /')->assertSee('Disallow: /licence/')->assertSee('/sitemap.xml');
    $this->get('http://'.config('app.domaine').'/robots.txt')->assertSee('Disallow: /organisateur')->assertDontSee('Sitemap');
});

test('la billetterie et les votes ont chacun leur page', function () {
    dansOrganisation($this->organisation, function () {
        OffreBillet::query()->create(['tournoi_id' => $this->tournoi->id, 'libelle' => 'Tribune', 'prix' => 1000]);
        Vote::query()->create(['titre' => 'Meilleur joueur', 'est_publie' => true]);
    });

    $this->get($this->site.'/')->assertSee('href="/billets"', false)->assertSee('href="/votes"', false);
    $this->get($this->site.'/billets')->assertOk()->assertSee('Tribune')->assertSee('Coupe du quartier');
    $this->get($this->site.'/votes')->assertOk()->assertSee('Meilleur joueur');
});

test('le guide ne parle que de ce que l’organisation propose', function () {
    $this->get($this->site.'/guide')->assertOk()->assertSee('Prendre un billet')->assertSee('inscrire votre équipe');
    Feature::for($this->organisation)->deactivate(Fonction::Billetterie->drapeau());
    $this->get($this->site.'/guide')->assertOk()->assertDontSee('Prendre un billet')->assertSee('Voter');
});

test('les réseaux sociaux du profil s’affichent au pied des pages', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ProfilOrganisation::class)->fillForm(['reseaux' => ['facebook' => 'javascript:alert(1)']])->call('save')->assertHasFormErrors(['reseaux.facebook']);
    Livewire::test(ProfilOrganisation::class)->fillForm(['reseaux' => ['facebook' => 'https://www.facebook.com/toumodi']])->call('save')->assertHasNoFormErrors();

    expect($this->organisation->fresh()->reseaux)->toBe(['facebook' => 'https://www.facebook.com/toumodi']);
    $this->get($this->site.'/contact')->assertSee('https://www.facebook.com/toumodi')->assertDontSee('Instagram');
});
