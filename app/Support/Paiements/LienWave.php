<?php

namespace App\Support\Paiements;

/**
 * Lien de paiement Wave d'un marchand, avec le montant exact déjà rempli (repris de Mondialito Sports : Wave). Ce n'est
 * pas une API : le client paie dans son application Wave, puis envoie son reçu.
 */
final class LienWave
{
    public static function avecMontant(string $lien, int $montant): string
    {
        $base = self::nettoyer($lien);

        return $base.(str_contains($base, '?') ? '&' : '?').'amount='.$montant;
    }

    /**
     * Retire un « amount=… » déjà collé au lien copié depuis Wave.
     */
    public static function nettoyer(string $lien): string
    {
        [$chemin, $requete] = explode('?', trim($lien), 2) + [1 => ''];
        parse_str($requete, $parametres);
        unset($parametres['amount']);

        return $parametres === [] ? $chemin : $chemin.'?'.http_build_query($parametres);
    }

    /**
     * Seulement une adresse de Wave : un autre site ne peut pas se faire passer pour la page de paiement.
     */
    public static function estAccepte(string $lien): bool
    {
        $parties = parse_url(trim($lien));

        return ($parties['scheme'] ?? null) === 'https' && preg_match('/^([a-z0-9-]+\.)*wave\.com$/i', $parties['host'] ?? '') === 1
            && ! isset($parties['user']) && ! isset($parties['port']);
    }
}
