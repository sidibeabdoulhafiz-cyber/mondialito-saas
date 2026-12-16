<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use App\Support\Marque;
use Closure;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dans l'espace d'une organisation qui a sa couleur, les écrans prennent cette couleur au lieu de celle du SaaS.
 */
class AppliquerLaCharte
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organisation = Filament::getTenant();

        if ($organisation instanceof Organisation && $organisation->couleur) {
            $couleur = Filament::getCurrentPanel()?->getId() === 'equipe' ? Marque::couleurEquipe($organisation) : Marque::couleur($organisation);
            FilamentColor::register(['primary' => Marque::palette($couleur)]);
        }

        return $next($request);
    }
}
