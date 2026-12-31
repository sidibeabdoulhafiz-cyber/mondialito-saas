<?php

namespace App\Support\Comptes;

use App\Models\User;
use App\Support\Exploitation\Demo;
use App\Support\Marque;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Support\Facades\Log;

/**
 * Double authentification par application (Google Authenticator, Authy…), avec codes de secours. La même pour tous les
 * espaces : le code est demandé quelle que soit la page de connexion utilisée.
 */
final class DoubleAuthentification
{
    public static function application(): AppAuthentication
    {
        return AppAuthentication::make()->recoverable()->brandName(Marque::nom());
    }

    /**
     * Le compte doit-il encore l'activer avant d'ouvrir un tournoi ? Jamais sur le site de démonstration.
     */
    public static function estDue(User $compte): bool
    {
        return blank($compte->getAppAuthenticationSecret()) && ! Demo::estActive();
    }

    /**
     * Téléphone et codes de secours perdus : la plateforme retire la double authentification, à réactiver ensuite.
     */
    public static function reinitialiser(User $compte, User $par): void
    {
        abort_unless($par->estSuperAdmin() && ! $compte->is($par), 403);

        $compte->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
        Log::info('Double authentification réinitialisée par la plateforme', ['compte' => $compte->id, 'par' => $par->id]);
    }
}
