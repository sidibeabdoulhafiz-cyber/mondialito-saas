<?php

namespace App\Http\Middleware;

use App\Enums\Fonction;
use App\Enums\StatutOrganisation;
use App\Models\Organisation;
use App\Support\OrganisationCourante;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Définit l'organisation courante à partir du sous-domaine visité ({organisation}.domaine).
 *
 * Une organisation inconnue ou pas encore validée répond 404.
 */
class ResoudreOrganisationParSousDomaine
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $slug = $route?->parameter('organisation');

        $organisation = is_string($slug)
            ? Organisation::query()
                ->where('slug', $slug)
                ->where('statut', '!=', StatutOrganisation::EnAttente->value)
                ->first()
            : null;

        abort_if($organisation === null, 404);
        // Page publique fermée par la plateforme : seuls les achats déjà faits et les licences restent lisibles.
        abort_unless($route->named('organisation.achat*', 'organisation.licence*') || $organisation->aLaFonction(Fonction::PagePublique), 404);

        $this->organisationCourante->definir($organisation);
        $route->forgetParameter('organisation');

        return $next($request);
    }
}
