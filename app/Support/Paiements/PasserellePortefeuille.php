<?php

namespace App\Support\Paiements;

/**
 * Portefeuille : les ventes de l'organisation s'y ajoutent, commission déjà retenue, puis elle demande ses retraits.
 *
 * Mode test seulement, comme le paiement de test : garder l'argent d'un autre demande un prestataire agréé et un avis
 * juridique (cahier des charges, modèles B et C). Le vrai prestataire remplacera cette classe.
 */
class PasserellePortefeuille extends PasserelleTest
{
    public function nom(): string
    {
        return 'portefeuille';
    }
}
