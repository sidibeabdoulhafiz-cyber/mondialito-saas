<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Filament\Organisateur\Resources\Rencontres\Pages\VerifierLaFiche;
use App\Filament\Organisateur\Resources\Rencontres\RencontreResource;
use App\Models\Equipe;
use App\Models\FicheCochee;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use App\Support\Tournois\VerificationFiche;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->controleur = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->organisation->ajouterMembre($this->controleur, RoleOrganisation::Controleur);

    dansOrganisation($this->organisation, function (): void {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);
        $this->rencontre = $tournoi->rencontres()->orderBy('id')->first();
        $this->buteur = Joueur::factory()->create(['equipe_id' => $this->rencontre->equipe_domicile_id]);
        $this->adversaire = Joueur::factory()->create(['equipe_id' => $this->rencontre->equipe_exterieur_id]);

        // Fiche imprimée : 11 cases par joueur, dans l'ordre de FicheACocherPdf.
        $cases = [];
        foreach ([$this->buteur, $this->adversaire] as $joueur) {
            foreach (['buts' => 5, 'pen' => 2, 'csc' => 1, 'j' => 1, 'j2' => 1, 'r' => 1] as $k => $n) {
                foreach (range(1, $n) as $_) {
                    $cases[] = ['j' => $joueur->id, 'e' => $joueur->equipe_id, 'k' => $k, 'x' => 0, 'y' => 0, 's' => 30];
                }
            }
        }
        $this->fiche = new FicheCochee;
        $this->fiche->forceFill(['rencontre_id' => $this->rencontre->id, 'code' => 'ABCD1234', 'layout' => ['w' => 2339, 'h' => 1654, 'marqueurs' => [], 'cases' => $cases]])->save();

        // Match : 2 buts du buteur (dont un penalty), un jaune à l'adversaire, score 2-0.
        Resultats::demarrer($this->rencontre);
        FeuilleDeMatch::ajouterBut($this->rencontre->fresh(), $this->buteur->id, 10);
        FeuilleDeMatch::ajouterBut($this->rencontre->fresh(), $this->buteur->id, 60, TypeBut::Penalty);
        FeuilleDeMatch::ajouterCarton($this->rencontre->fresh(), $this->adversaire->id, 30, TypeCarton::Jaune);
    });
});

/**
 * Valeurs lues : 1 pour les cases cochées (index dans l'ordre du layout), 0 ailleurs.
 *
 * @param  list<int>  $cochees
 * @return list<float>
 */
function lecture(array $cochees): array
{
    return array_map(fn (int $i): float => in_array($i, $cochees, true) ? 0.4 : 0.0, range(0, 21));
}

test('la fiche qui concorde avec le match est marquée vérifiée', function () {
    // Buteur : cases 0 et 1 (2 buts), 5 (penalty) ; adversaire : case 11 + 8 = 19 (jaune).
    $resultat = dansOrganisation($this->organisation, fn () => app(VerificationFiche::class)->verifier($this->fiche, lecture([0, 1, 5, 19]), $this->admin));

    expect($resultat['conforme'])->toBeTrue()
        ->and($resultat['score_fiche'])->toBe([2, 0])
        ->and($this->fiche->fresh()->verifiee_par)->toBe($this->admin->id);
});

test('les écarts sont listés en clair, et la fiche n\'est pas vérifiée', function () {
    $resultat = dansOrganisation($this->organisation, fn () => app(VerificationFiche::class)->verifier($this->fiche, lecture([0, 19]), $this->admin));

    expect($resultat['conforme'])->toBeFalse()
        ->and($resultat['ecarts'])->toContain($this->buteur->nomComplet().' ('.dansOrganisation($this->organisation, fn () => $this->buteur->equipe->nom).') : 1 but coché sur la fiche, 2 enregistrés.')
        ->and($resultat['ecarts'])->toContain('Score d’après la fiche : 1-0 ; score enregistré : 2-0.')
        ->and($this->fiche->fresh()->verifiee_at)->toBeNull();

    expect(fn () => dansOrganisation($this->organisation, fn () => app(VerificationFiche::class)->verifier($this->fiche, [0.5])))
        ->toThrow(InvalidArgumentException::class);
});

test('depuis la page : la lecture envoyée est comparée ; le contrôleur n\'y a pas accès', function () {
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(VerifierLaFiche::class, ['record' => $this->rencontre->ulid])
        ->assertSee('Prendre la photo de la fiche')
        ->call('comparer', 'ABCD1234', lecture([0, 1, 5, 19]))
        ->assertSee('La fiche concorde avec le match');

    Livewire::test(VerifierLaFiche::class, ['record' => $this->rencontre->ulid])
        ->call('comparer', 'AUTRE999', lecture([0]))
        ->assertSee('Cette fiche appartient à un autre match.');

    entrerDansLEspace($this->controleur, $this->organisation);
    $this->get(RencontreResource::getUrl('verifierFiche', ['record' => $this->rencontre], tenant: $this->organisation))
        ->assertForbidden();
});
