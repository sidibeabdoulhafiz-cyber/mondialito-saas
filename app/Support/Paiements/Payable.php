<?php

namespace App\Support\Paiements;

use App\Models\Paiement;

/**
 * Ce qui peut être payé en ligne (repris de Mondialito Sports) : billets, voix d'un vote, licences, inscription
 * d'une équipe.
 */
interface Payable
{
    /**
     * « 2 billets « Tribune » · Mondialito 2026 ».
     */
    public function libellePaiement(): string;

    /**
     * Raison pour laquelle cet achat ne peut plus être payé (null = payable).
     */
    public function motifNonPayable(): ?string;

    /**
     * Raison pour laquelle le client ne peut plus annuler cet achat (null = annulable).
     */
    public function motifNonAnnulable(): ?string;

    /**
     * Appelé une seule fois, quand le paiement est confirmé.
     */
    public function apresPaiementValide(Paiement $paiement): void;

    /**
     * Appelé quand le client renonce à un achat qu'il n'a pas payé.
     */
    public function apresAnnulation(Paiement $paiement): void;

    /**
     * Textes et lien de retour de la page de paiement.
     *
     * @return array{attente: string, confirme: string, annulation?: string, libelle: string, url: string}
     */
    public function suiviPaiement(): array;
}
