<?php

namespace App\Support\Sms;

use Throwable;

/**
 * Transport des SMS. À écrire une fois pour le prestataire choisi.
 */
interface EnvoiSms
{
    /**
     * @param  string  $numero  numéro international, ex. +2250700000001
     *
     * @throws Throwable si le SMS n'est pas accepté
     */
    public function envoyer(string $numero, string $texte): void;

    public function estConfigure(): bool;

    public function estTest(): bool;
}
