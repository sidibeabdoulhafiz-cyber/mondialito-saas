<?php

namespace App\Support\Paiements;

use App\Models\CompteEncaissement;
use App\Models\Paiement;

/**
 * Wave manuel (repris de Mondialito Sports, moyen de secours du cahier des charges) : Wave ne nous dit rien, seul un
 * administrateur de l'organisation valide le paiement, d'après le reçu envoyé par le client.
 */
class PasserelleWave implements PasserellePaiement
{
    public function __construct(private CompteEncaissement $compte) {}

    public function nom(): string
    {
        return 'wave';
    }

    public function estTest(): bool
    {
        return false;
    }

    public function ouvrir(Paiement $paiement): array
    {
        return ['session' => 'wave_'.$paiement->reference, 'url' => LienWave::avecMontant((string) $this->compte->wave_lien, $paiement->montant)];
    }

    public function etat(Paiement $paiement): array
    {
        return ['statut' => 'en_attente'];
    }
}
