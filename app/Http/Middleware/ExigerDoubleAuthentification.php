<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use App\Models\User;
use App\Support\Exploitation\Demo;
use Closure;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Double authentification obligatoire (cahier des charges, « Rôles » et « Sécurité ») pour les super administrateurs
 * dans la console plateforme, et pour les propriétaires et administrateurs dans l'espace de leur organisation, dès qu'un
 * tournoi est sorti du brouillon : avant, l'organisateur découvre son espace sans installer d'application.
 * Le reste du staff peut l'activer dans son profil. Une fois activée, le code est demandé à chaque connexion.
 */
class ExigerDoubleAuthentification
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || filled($user->getAppAuthenticationSecret()) || ! $this->estExigee($request, $user)) {
            return $next($request);
        }

        return redirect()->guest($this->panneau()->getSetUpRequiredMultiFactorAuthenticationUrl());
    }

    private function estExigee(Request $request, User $user): bool
    {
        if ($this->panneau()->getId() === 'plateforme') {
            return $user->estSuperAdmin();
        }

        // Démonstration : un prospect entre sans installer d'application. La console, elle, reste protégée.
        if (Demo::estActive()) {
            return false;
        }

        // Pages de l'espace : l'organisation vient de Filament ; documents PDF et pièces jointes : de l'adresse.
        $organisation = Filament::getTenant() ?? $request->route('organisation');

        return $organisation instanceof Organisation && ($organisation->roleDe($user)?->peutAdministrer() ?? false)
            && $organisation->aOuvertUnTournoi();
    }

    /**
     * Les documents PDF et pièces jointes n'ont pas de panneau : ils dépendent de l'espace organisateur.
     */
    private function panneau(): Panel
    {
        return Filament::getCurrentPanel() ?? Filament::getPanel('organisateur');
    }
}
