<?php

namespace App\Support\Facturation;

/**
 * Texte de départ du contrat organisateur, tiré des règles du cahier des charges. Ce n'est pas un avis juridique : la
 * plateforme le fait relire, le complète, puis le publie.
 */
final class TexteDuContrat
{
    public const PROPOSITION = <<<'TEXTE'
        ## 1. Objet

        La plateforme met à la disposition de l'organisateur un espace pour gérer ses compétitions, ses équipes, sa billetterie et ses ventes en ligne.

        ## 2. Encaissement

        L'organisateur encaisse ses ventes sur son propre compte, ouvert à son nom chez un prestataire de paiement. La plateforme ne reçoit et ne détient jamais cet argent.

        L'organisateur est le vendeur. Il répond de ses prix, de la tenue des matchs et des remboursements dus à ses clients.

        ## 3. Abonnement et commission

        L'organisateur paie l'abonnement de son forfait et une commission sur ses ventes en ligne. Le taux est affiché dans son espace. Chaque vente garde le taux du jour où elle a été faite.

        Une facture est émise chaque mois à partir du registre des ventes. Impayée, elle entraîne la fermeture de la gestion après 7 jours de grâce. Les pages publiques et l'historique restent consultables. La gestion rouvre dès le paiement.

        ## 4. Données personnelles

        L'organisateur est responsable des données qu'il recueille sur ses équipes, ses joueurs et ses clients, selon la loi ivoirienne n° 2013-450. Il ne demande que le nécessaire, en particulier pour les mineurs, et obtient les accords utiles. La plateforme traite ces données pour son compte et les protège.

        ## 5. Bon usage

        L'organisateur garde ses accès secrets, nomme son staff sous sa responsabilité et ne publie rien d'illicite. La plateforme peut suspendre un espace en cas de fraude ou d'abus, en indiquant le motif.

        ## 6. Durée et fin

        Le contrat commence à sa signature. L'organisateur peut l'arrêter à tout moment ; les factures déjà émises restent dues. Il peut demander l'export de ses données.

        ## 7. À compléter

        Identité et adresse de la plateforme, responsabilité et garanties, loi applicable et tribunal compétent.
        TEXTE;
}
