<?php

namespace App\Support\Paiements;

use App\Models\Paiement;
use RuntimeException;

/**
 * Prestataire de paiement (cahier des charges : interface commune, aucun prestataire codé en dur). Chaque organisation
 * encaisse sur son propre compte ; la passerelle le retrouve par l'organisation du paiement.
 */
interface PasserellePaiement
{
    /**
     * Nom enregistré avec chaque paiement.
     */
    public function nom(): string;

    /**
     * Aucun argent réel ne circule.
     */
    public function estTest(): bool;

    /**
     * Ouvre une page de paiement pour le montant exact.
     *
     * @return array{session: string, url: string}
     *
     * @throws RuntimeException si le prestataire refuse ou ne répond pas (message affichable au client)
     */
    public function ouvrir(Paiement $paiement): array;

    /**
     * État du paiement demandé au prestataire lui-même, jamais déduit du retour du navigateur.
     *
     * @return array{statut: 'en_attente'|'paye'|'echoue', transaction?: string, frais?: int}
     */
    public function etat(Paiement $paiement): array;
}
