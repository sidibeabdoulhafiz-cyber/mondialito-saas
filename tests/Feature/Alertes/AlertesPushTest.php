<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\NotificationsPush\Pages\ManageNotificationsPush;
use App\Jobs\EnvoyerNotificationPush;
use App\Models\AbonnementPush;
use App\Models\Actualite;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\NotificationPush;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Push\EnvoiPush;
use App\Support\Push\Notificateur;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

/**
 * Transport factice : note les envois, et répond « expire » pour les adresses qui contiennent « expire ».
 */
class TransportPushFactice implements EnvoiPush
{
    /** @var list<array{abonnements: list<int>, charge: array<string, mixed>}> */
    public array $envois = [];

    public function estConfigure(): bool
    {
        return true;
    }

    public function envoyer(Collection $abonnements, array $chargeUtile): array
    {
        $this->envois[] = ['abonnements' => $abonnements->pluck('id')->all(), 'charge' => $chargeUtile];

        return $abonnements->mapWithKeys(fn (AbonnementPush $abonnement): array => [$abonnement->id => str_contains($abonnement->endpoint, 'expire') ? 'expire' : 'ok'])->all();
    }
}

beforeEach(function () {
    // Rubrique fermée par défaut : ouverte ici pour vérifier qu'elle marche encore.
    config(['app.actualites' => true]);
    config(['services.webpush.cle_publique' => 'cle-publique-de-test']);
    $this->transport = new TransportPushFactice;
    app()->instance(EnvoiPush::class, $this->transport);

    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');
    $this->cles = ['p256dh' => 'BEl62iUYgUivxIkv69yViEuiBIa-Ib9-SkvMeAtA3LFgDzkrxZJjSgSnfckjBJuBkr3qBUYIHBQFLXYp5Nksh8U', 'auth' => 'tBHItJI5svbpez7KI4CCXg'];
});

function abonner(string $endpoint, array $themes): void
{
    test()->postJson(test()->site.'/alertes/abonnement', ['endpoint' => $endpoint, 'keys' => test()->cles, 'themes' => $themes])->assertSuccessful();
}

test('un visiteur choisit ses sujets, suit un tournoi, puis arrête ; le site propose les alertes', function () {
    $tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]));
    $this->get($this->site.'/tournois/'.$tournoi->slug)->assertSee('data-suivre-tournoi="'.$tournoi->id.'"', false)->assertSee('Recevoir les alertes');

    abonner('https://push.example.com/a', ['matchs', 'actualites']);
    $this->postJson($this->site.'/alertes/abonnement/etat', ['endpoint' => 'https://push.example.com/a'])->assertJson(['abonne' => true, 'themes' => ['matchs', 'actualites']]);

    $this->postJson($this->site.'/alertes/suivi', ['endpoint' => 'https://push.example.com/a', 'keys' => $this->cles, 'tournoi_id' => $tournoi->id, 'suivre' => true])->assertJson(['suit' => true]);

    // Arrêter les sujets garde l'abonnement tant qu'un tournoi est suivi.
    $this->deleteJson($this->site.'/alertes/abonnement', ['endpoint' => 'https://push.example.com/a'])->assertJson(['garde' => true]);
    $this->postJson($this->site.'/alertes/suivi/etat', ['endpoint' => 'https://push.example.com/a', 'tournoi_id' => $tournoi->id])->assertJson(['suit' => true]);

    $this->postJson($this->site.'/alertes/abonnement', ['endpoint' => 'https://push.example.com/a', 'keys' => $this->cles, 'themes' => []])->assertJsonValidationErrors('themes');
    expect(dansOrganisation($this->organisation, fn () => AbonnementPush::query()->sole()->themes))->toBe([]);
});

test('un article publié part aux abonnés du sujet ; l\'abonnement expiré est supprimé', function () {
    Bus::fake([EnvoyerNotificationPush::class]);
    abonner('https://push.example.com/articles', ['actualites']);
    abonner('https://push.example.com/expire', ['actualites']);
    abonner('https://push.example.com/matchs', ['matchs']);

    dansOrganisation($this->organisation, fn () => Actualite::query()->create(['titre' => 'La finale à Toumodi', 'contenu' => 'Dimanche.']));
    $notification = dansOrganisation($this->organisation, fn () => NotificationPush::query()->sole());
    expect($notification->declencheur)->toBe('actualite_publiee')->and($notification->url)->toBe('/actualites/la-finale-a-toumodi');
    Bus::assertDispatched(EnvoyerNotificationPush::class);

    (new EnvoyerNotificationPush($notification->id))->handle(app(Notificateur::class), app(OrganisationCourante::class));

    expect($this->transport->envois)->toHaveCount(1)->and($this->transport->envois[0]['abonnements'])->toHaveCount(2)
        ->and($this->transport->envois[0]['charge']['titre'])->toBe('Nouvel article')
        ->and($notification->fresh())->statut->toBe('partielle')->nb_succes->toBe(1)->nb_expires->toBe(1)
        ->and(dansOrganisation($this->organisation, fn () => AbonnementPush::query()->count()))->toBe(2);
});

test('coup d\'envoi et score final d\'un match publié, une seule fois chacun', function () {
    Bus::fake([EnvoyerNotificationPush::class]);
    $match = dansOrganisation($this->organisation, function (): Rencontre {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);
        $match = $tournoi->rencontres()->orderBy('numero')->first();
        Resultats::demarrer($match);
        $match->forceFill(['statut' => StatutRencontre::Planifie])->save();
        Resultats::demarrer($match->fresh());

        return $match->fresh();
    });

    $declencheurs = dansOrganisation($this->organisation, fn () => NotificationPush::query()->pluck('declencheur')->all());
    expect(array_count_values($declencheurs)['match_commence'] ?? 0)->toBe(1)
        ->and(dansOrganisation($this->organisation, fn () => NotificationPush::query()->where('declencheur', 'match_commence')->sole()->cible_tournoi_id))->toBe($match->tournoi_id);
});

test('l\'organisateur envoie une alerte ; sans la fonction dans le forfait, rien ne part', function () {
    Bus::fake([EnvoyerNotificationPush::class]);
    abonner('https://push.example.com/a', ['annonces']);
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ManageNotificationsPush::class)
        ->callAction('envoyer', ['titre' => 'Finale avancée', 'corps' => 'Coup d’envoi à 15 h.', 'cible' => 'theme', 'theme' => 'annonces'])
        ->assertNotified('Alerte en cours d’envoi à 1 navigateur.');

    $forfait = Forfait::query()->create(['slug' => 'base', 'nom' => 'Base', 'fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();

    dansOrganisation($this->organisation, fn () => Actualite::query()->create(['titre' => 'Rien', 'contenu' => 'x']));
    $this->postJson($this->site.'/alertes/abonnement', ['endpoint' => 'https://push.example.com/b', 'keys' => $this->cles, 'themes' => ['matchs']])->assertNotFound();
    expect(dansOrganisation($this->organisation, fn () => NotificationPush::query()->count()))->toBe(1);
});
