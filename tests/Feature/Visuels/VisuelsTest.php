<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Rencontres\Pages\ListRencontres;
use App\Models\Actualite;
use App\Models\But;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Visuels\ResumeMatch;
use App\Support\Visuels\VisuelPartage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    // Rubrique fermée par défaut : ouverte ici pour vérifier qu'elle marche encore.
    config(['app.actualites' => true]);
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'couleur' => '#0EA5E9']);

    $this->match = dansOrganisation($this->organisation, function (): Rencontre {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);

        return $tournoi->rencontres()->orderBy('numero')->first();
    });
    $this->url = 'http://toumodi.'.config('app.domaine').'/visuels/match/'.$this->match->ulid;
});

test('le visuel d\'un match publié se dessine aux deux formats, et se refait quand le match change', function () {
    $this->get($this->url.'/lien.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get($this->url.'/affiche.jpg?telecharger=1')->assertOk()->assertDownload();

    $premier = dansOrganisation($this->organisation, fn () => VisuelPartage::match($this->match->fresh(), 'affiche'));
    expect(getimagesize($premier))->toMatchArray([0 => 1080, 1 => 1350]);

    dansOrganisation($this->organisation, fn () => $this->match->forceFill(['terrain' => 'Stade municipal'])->save());
    $second = dansOrganisation($this->organisation, fn () => VisuelPartage::match($this->match->fresh(), 'affiche'));
    expect($second)->not->toBe($premier)->and(is_file($premier))->toBeFalse();
});

test('l\'organisateur partage un match ; sans la fonction, ni visuel ni bouton', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ListRencontres::class)->assertTableActionVisible('partager', $this->match);

    $forfait = Forfait::query()->create(['slug' => 'base', 'nom' => 'Base', 'fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();
    entrerDansLEspace($this->admin, $this->organisation->fresh());

    Livewire::test(ListRencontres::class)->assertTableActionHidden('partager', $this->match);
    $this->get($this->url.'/lien.jpg')->assertNotFound();
});

test('un article publié a sa miniature de partage et son affiche ; un brouillon n\'en a pas', function () {
    [$publie, $brouillon] = dansOrganisation($this->organisation, fn (): array => [
        Actualite::query()->create(['titre' => 'La finale aura lieu dimanche au stade municipal', 'categorie' => 'Annonce', 'contenu' => 'Venez nombreux.']),
        Actualite::query()->create(['titre' => 'Brouillon', 'contenu' => 'x', 'est_publie' => false]),
    ]);
    $site = 'http://toumodi.'.config('app.domaine');

    $lien = $this->get($site.'/visuels/actualite/'.$publie->slug.'/lien.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(getimagesize($lien->baseResponse->getFile()->getPathname())[1])->toBe(630);
    $this->get($site.'/visuels/actualite/'.$publie->slug.'/affiche.jpg?telecharger=1')->assertOk()->assertDownload();
    $this->get($site.'/actualites/'.$publie->slug)->assertSee('/visuels/actualite/'.$publie->slug.'/lien.jpg', false)->assertSee('Télécharger l’affiche');
    $this->get($site.'/visuels/actualite/'.$brouillon->slug.'/lien.jpg')->assertNotFound();
});

test('un match terminé a son résumé PDF, avec ses buteurs regroupés ; un match à venir n\'en a pas', function () {
    $this->get($this->url.'/resume.pdf')->assertNotFound();

    dansOrganisation($this->organisation, function (): void {
        $joueur = Joueur::factory()->create(['equipe_id' => $this->match->equipe_domicile_id, 'prenom' => 'Awa', 'nom' => 'Koné']);
        $adversaire = Joueur::factory()->create(['equipe_id' => $this->match->equipe_exterieur_id, 'prenom' => 'Ali', 'nom' => 'Traoré']);
        foreach ([[12, 'normal', $joueur->id, $this->match->equipe_domicile_id], [40, 'penalty', $joueur->id, $this->match->equipe_domicile_id], [55, 'csc', $adversaire->id, $this->match->equipe_exterieur_id]] as [$minute, $type, $joueurId, $equipeId]) {
            But::query()->forceCreate(['uuid' => (string) Str::uuid(), 'rencontre_id' => $this->match->id, 'equipe_id' => $equipeId,
                'joueur_id' => $joueurId, 'minute' => $minute, 'type' => $type, 'auteur_id' => $this->admin->id, 'organisation_id' => $this->organisation->id]);
        }
        $this->match->forceFill(['score_domicile' => 3, 'score_exterieur' => 0, 'statut' => StatutRencontre::Termine])->save();

        expect(ResumeMatch::buteurs($this->match->fresh()))->toBe([
            $this->match->equipe_domicile_id => ['Awa Koné 12\'', 'Awa Koné 40\' (pén.)', 'Ali Traoré 55\' (csc)'],
            $this->match->equipe_exterieur_id => [],
        ]);
    });

    $this->get($this->url.'/resume.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(getimagesize(dansOrganisation($this->organisation, fn () => VisuelPartage::match($this->match->fresh(), 'affiche'))))->toMatchArray([0 => 1080, 1 => 1350]);
});
