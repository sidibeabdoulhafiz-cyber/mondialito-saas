<?php

namespace App\Http\Middleware;

use App\Support\Organisations\DomainePropre;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Une visite sur le domaine propre d'une organisation est traitée comme une visite sur son sous-domaine, avant le
 * choix de la route. Les adresses produites dans la page gardent le domaine visité.
 */
class ServirLeDomainePropre
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $hote = $request->getHost();
        $plateforme = (string) config('app.domaine');

        if ($hote !== $plateforme && ! str_ends_with($hote, '.'.$plateforme) && ($organisation = DomainePropre::organisation($hote))) {
            URL::useOrigin($request->getSchemeAndHttpHost());
            $port = parse_url($request->getSchemeAndHttpHost(), PHP_URL_PORT);
            $request->headers->set('HOST', $organisation->slug.'.'.$plateforme.($port ? ':'.$port : ''));
        }

        return $next($request);
    }
}
