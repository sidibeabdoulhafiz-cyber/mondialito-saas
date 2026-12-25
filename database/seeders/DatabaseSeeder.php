<?php

namespace Database\Seeders;

use App\Enums\ChoixRepechage;
use App\Enums\FormatTournoi;
use App\Enums\PosteJoueur;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Models\Arbitre;
use App\Models\DemandePresidence;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Exploitation\Demo;
use App\Support\OrganisationCourante;
use App\Support\Tournois\Etapes;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use App\Support\Tournois\TableauPersonnalise;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Données de démonstration, pour le développement local uniquement.
 *
 * Comptes créés (mot de passe : « password ») :
 * - admin@mondialito.test : super-administrateur, console /plateforme
 * - organisateur@mondialito.test : propriétaire de « Mondialito de Toumodi », espace /organisateur
 * - president@mondialito.test : président d'équipe à Toumodi, espace /espace
 * - supporter@mondialito.test : sa demande de présidence attend la décision de l'organisation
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
            // Site de démonstration ouvert au public : personne n'entre dans la console avec le mot de passe connu.
            ...(Demo::estActive() ? ['password' => Str::random(40)] : []),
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

        $president = User::factory()->create(['name' => 'Président de démo', 'email' => 'president@mondialito.test']);
        $toumodi->ajouterMembre($president, RoleOrganisation::PresidentEquipe);
        $supporter = User::factory()->create(['name' => 'Supporter de démo', 'email' => 'supporter@mondialito.test']);

        app(OrganisationCourante::class)->pour($toumodi, function () use ($president, $supporter): void {
            $this->tournois();
            $this->equipes($president);

            DemandePresidence::factory()->create([
                'user_id' => $supporter->id,
                'equipe' => 'Aigles de Kpouébo',
                'message' => 'Je préside l’équipe du quartier depuis trois saisons.',
            ]);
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

    /**
     * Coupe des quartiers (en cours) : 12 équipes inscrites, 1 à valider, 4 poules tirées et leurs matchs joués ; Challenge de Pâques : l'équipe du président de démo et son effectif.
     */
    private function equipes(User $president): void
    {
        $coupe = Tournoi::query()->where('slug', 'coupe-des-quartiers')->sole();
        $quartiers = ['Commerce', 'Dioulabougou', 'Résidentiel', 'Habitat', 'Kokumbo', 'Sokoura',
            'Ahougnansou', 'Belleville', 'Bromakoté', 'Petit-Paris', 'Assabou', 'Kpangban'];

        foreach ($quartiers as $quartier) {
            $equipe = Equipe::factory()->inscrite()->create([
                'tournoi_id' => $coupe->id,
                'nom' => 'AS '.$quartier,
                'ville' => $quartier,
            ]);

            // Un effectif pour remplir les feuilles de match de la démo.
            foreach (range(1, 7) as $numero) {
                Joueur::factory()->create(['equipe_id' => $equipe->id, 'numero' => $numero]);
            }
        }

        Equipe::factory()->create(['tournoi_id' => $coupe->id, 'nom' => 'Étoile de Broukro', 'ville' => 'Broukro']);

        // Arbitres de l'organisation, à désigner sur les matchs.
        foreach ([['Moussa', 'Traoré'], ['Aya', 'Kouassi'], ['Ibrahim', 'Bamba']] as [$prenom, $nom]) {
            Arbitre::factory()->create(['prenom' => $prenom, 'nom' => $nom]);
        }

        // Poules tirées, tournoi en cours et matchs de poule joués : la phase finale est prête à être préparée.
        Poules::creer($coupe, Poules::nombreConseille($coupe));
        Poules::tirer($coupe, User::query()->where('email', 'organisateur@mondialito.test')->sole());
        MatchsDePoule::generer($coupe);
        $coupe->changerStatut(StatutTournoi::EnCours);

        $scores = [[2, 0], [1, 1], [3, 1], [0, 1], [2, 2], [4, 0], [1, 0], [0, 0], [2, 1], [1, 3], [0, 2], [3, 0]];
        foreach ($coupe->rencontres()->orderBy('numero')->get() as $i => $rencontre) {
            Resultats::enregistrerScore($rencontre, ...[...$scores[$i % count($scores)], true]);
        }

        $challenge = Tournoi::query()->where('slug', 'challenge-de-paques')->sole();
        $lions = $challenge->inscrireUneEquipe($president, ['nom' => 'Lions de Toumodi', 'ville' => 'Toumodi', 'telephone' => '07 01 02 03 04']);
        $lions->update(['entraineur' => 'Ibrahim Koné']);

        $effectif = [
            ['Yao', 'Koffi', PosteJoueur::Gardien, 1],
            ['Bamba', 'Souleymane', PosteJoueur::DefenseurCentral, 4],
            ['Kouassi', 'Jean-Marc', PosteJoueur::LateralDroit, 2],
            ['Traoré', 'Moussa', PosteJoueur::MilieuCentral, 8],
            ['Coulibaly', 'Adama', PosteJoueur::AilierGauche, 11],
            ['Konan', 'Didier', PosteJoueur::Attaquant, 9],
        ];

        foreach ($effectif as [$nom, $prenom, $poste, $numero]) {
            Joueur::factory()->create(['equipe_id' => $lions->id, 'nom' => $nom, 'prenom' => $prenom, 'poste' => $poste, 'numero' => $numero]);
        }
    }
}
