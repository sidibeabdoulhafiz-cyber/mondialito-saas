<?php

namespace App\Support\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Envoi de test : écrit dans le journal du site, n'envoie rien, jamais en production.
 */
class EnvoiSmsTest implements EnvoiSms
{
    public function envoyer(string $numero, string $texte): void
    {
        Log::info('SMS de test vers '.Sms::masquer($numero).' : '.$texte);
    }

    public function estConfigure(): bool
    {
        return config('sms.fournisseur') === 'test' && ! app()->isProduction();
    }

    public function estTest(): bool
    {
        return true;
    }
}
