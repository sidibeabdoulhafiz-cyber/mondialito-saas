<?php

namespace Database\Seeders;

use App\Enums\ChoixRepechage;
use App\Enums\FormatTournoi;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Tournois\Etapes;
use App\Support\Tournois\TableauPersonnalise;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Données de démonstration, pour le développement local uniquement.
 *
 * Comptes créés (mot de passe : « password ») :
 * - admin@mondialito.test : super-administrateur, console /plateforme
 * - organisateur@mondialito.test : propriétaire de « Mondialito de Toumodi », espace /organisateur
 *
 * Espace public : http://toumodi.localhost:8000
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les données de démonstration (comptes au mot de passe connu) ne se chargent jamais en production.');
        }

        User::factory()->superAdmin()->create([
            'name' => 'Admin plateforme',
            'email' => 'admin@mondialito.test',
        ]);

        $organisateur = User::factory()->create([
            'name' => 'Organisateur de démo',
            'email' => 'organisateur@mondialito.test',
        ]);

        $toumodi = Organisation::factory()->avecMembre($organisateur)->create([
            'nom' => 'Mondialito de Toumodi',
            'slug' => 'toumodi',
            'statut' => StatutOrganisation::Active,
        ]);

        app(OrganisationCourante::class)->pour($toumodi, function (): void {
            $this->tournois();
        });
    }

    private function tournois(): void
    {
        $enCours = Tournoi::factory()->create([
            'nom' => 'Mondialito 2026',
            'numero_edition' => 5,
            'lieu' => 'Stade municipal de Toumodi',
            'date_debut' => '2026-12-01',
            'date_fin' => '2026-12-28',
            'description' => 'Le grand tournoi de fin d\'année : 24 quartiers, un seul champion.',
            'max_equipes' => 24,
            'equipes_par_poule' => 4,
            'qualifies_par_poule' => 2,
            'systeme_croisement' => SystemeCroisement::Jumelees,
            'choix_repechage' => ChoixRepechage::MeilleursSuivants,
            'montant_inscription' => 25000,
            'petite_finale' => true,
        ]);
        $enCours->changerStatut(StatutTournoi::Ouvert);
        $enCours->changerStatut(StatutTournoi::EnCours);

        $ouvert = Tournoi::factory()->create([
            'nom' => 'Coupe des vacances',
            'lieu' => 'Terrain du lycée moderne',
            'date_debut' => '2027-07-15',
            'date_fin' => '2027-08-15',
            'format' => FormatTournoi::EliminationDirecte,
            'max_equipes' => 16,
            'equipes_par_poule' => null,
            'qualifies_par_poule' => null,
            'systeme_croisement' => null,
            'montant_inscription' => 10000,
        ]);
        $ouvert->changerStatut(StatutTournoi::Ouvert);

        $challenge = Tournoi::factory()->create([
            'nom' => 'Challenge de Pâques',
            'lieu' => 'Stade municipal de Toumodi',
            'date_debut' => '2027-04-01',
            'date_fin' => '2027-04-18',
            'description' => 'Le format Challenge : 24 équipes, les 4 meilleurs vainqueurs du premier tour filent en quarts.',
            'format' => FormatTournoi::Challenge,
            'max_equipes' => 24,
            'equipes_par_poule' => null,
            'qualifies_par_poule' => null,
            'systeme_croisement' => null,
            'etapes' => Etapes::challenge24(),
            'petite_finale' => true,
            'regle_nul' => 'tirs_au_but',
            'criteres' => ['buts_marques', 'difference_buts', 'fair_play', 'tirage_au_sort'],
            'tirage_at' => '2027-03-20 18:00',
            'tirage_lieu' => 'Salle de la mairie de Toumodi',
            'tirage_infos' => 'Présence obligatoire d’un représentant par équipe.',
            'montant_inscription' => 15000,
            'mis_en_avant' => true,
        ]);
        $challenge->changerStatut(StatutTournoi::Ouvert);

        $tableauDefini = Tournoi::factory()->create([
            'nom' => 'Coupe des quartiers',
            'lieu' => 'Terrain du quartier Commerce',
            'date_debut' => '2027-02-05',
            'date_fin' => '2027-02-27',
            'description' => '4 poules de 4, puis un tableau fixé à l’avance : 1er A contre 2e B, 1er B contre 2e A…',
            'max_equipes' => 16,
            'equipes_par_poule' => 4,
            'qualifies_par_poule' => 2,
            'systeme_croisement' => SystemeCroisement::Personnalise,
            'tableau_final' => TableauPersonnalise::MODELE_4_POULES,
            'regles_phases' => [['phase' => 'groupes', 'mode' => 'combinees', 'criteres' => ['confrontation_directe']]],
            'montant_inscription' => 5000,
            'est_epingle' => true,
        ]);
        $tableauDefini->changerStatut(StatutTournoi::Ouvert);

        Tournoi::factory()->create([
            'nom' => 'Tournoi inter-entreprises',
            'date_debut' => null,
            'systeme_croisement' => null,
        ]);
    }
}
