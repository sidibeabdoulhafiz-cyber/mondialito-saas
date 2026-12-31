<?php

namespace App\Support;

/**
 * Pages qui présentent la plateforme aux organisateurs, une par besoin : chacune répond à une recherche précise
 * (« calendrier de tournoi de football », « affiche de match »…). Elles ne citent que des fonctions qui existent.
 */
final class PagesOrganisateur
{
    /**
     * @return array<string, array{titre: string, court: string, intro: string, points: array<string, string>}>
     */
    public static function toutes(): array
    {
        return [
            'inscriptions-des-equipes' => [
                'titre' => 'Inscrire les équipes d’un tournoi de football',
                'court' => 'Les présidents inscrivent leur équipe depuis leur téléphone. Vous validez.',
                'intro' => 'Fini les listes sur papier et les messages perdus. Chaque président remplit sa fiche, ajoute ses joueurs et suit sa demande.',
                'points' => [
                    'Une page par tournoi' => 'Vous partagez un lien. Il montre les places restantes et ouvre l’inscription.',
                    'Liste d’attente' => 'Quand le tournoi est complet, l’équipe suivante attend et passe si une place se libère.',
                    'Effectifs contrôlés' => 'Le nombre de joueurs par équipe suit la limite que vous avez fixée.',
                ],
            ],
            'calendrier-et-poules' => [
                'titre' => 'Faire les poules et le calendrier d’un tournoi',
                'court' => 'Tirage au sort, matchs de poule et tableau final se préparent en quelques gestes.',
                'intro' => 'Vous choisissez un format, la plateforme crée les poules, place les équipes et prépare tous les matchs.',
                'points' => [
                    'Tirage au sort' => 'Les équipes sont réparties dans les poules, et le tirage reste écrit.',
                    'Calendrier à partager' => 'Le programme se télécharge en image ou en PDF, prêt pour WhatsApp.',
                    'Phase finale' => 'Les qualifiés entrent dans le tableau selon vos règles, même avec des meilleurs troisièmes.',
                ],
            ],
            'scores-et-classements' => [
                'titre' => 'Publier les scores et les classements en direct',
                'court' => 'Vous saisissez le but, la page publique et le classement suivent.',
                'intro' => 'La feuille de match se remplit au bord du terrain. Le public voit le score sans recharger la page.',
                'points' => [
                    'Feuille de match' => 'Buts, cartons et compositions s’enregistrent depuis un téléphone.',
                    'Classement expliqué' => 'Points, différence de buts, puis vos critères : chacun peut vérifier le calcul.',
                    'Buteurs et palmarès' => 'Les statistiques du tournoi se tiennent à jour toutes seules.',
                ],
            ],
            'affiches-de-match' => [
                'titre' => 'Créer des affiches de match aux couleurs du tournoi',
                'court' => 'Des modèles prêts à publier, avec les logos des équipes et vos couleurs.',
                'intro' => 'Vous choisissez un match et un modèle. Les noms, la date, les logos et les couleurs du tournoi se placent tout seuls.',
                'points' => [
                    'Vos couleurs' => 'Chaque tournoi garde son logo, ses couleurs et ses sponsors.',
                    'Tous les formats' => 'Publication, story et carré sont prêts en même temps.',
                    'Selon votre forfait' => 'Le nombre d’affiches, les logos de partenaires et les fichiers d’impression dépendent du forfait choisi.',
                ],
            ],
        ];
    }
}
