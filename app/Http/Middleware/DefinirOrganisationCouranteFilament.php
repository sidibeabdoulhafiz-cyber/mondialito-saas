<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use App\Support\OrganisationCourante;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dans l'espace organisateur, l'organisation choisie dans Filament devient l'organisation courante.
 */
class DefinirOrganisationCouranteFilament
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Organisation) {
            $this->organisationCourante->definir($tenant);
        }

        return $next($request);
    }
}
