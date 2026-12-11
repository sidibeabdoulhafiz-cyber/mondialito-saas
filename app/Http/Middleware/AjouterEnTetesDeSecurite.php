<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité envoyés avec chaque réponse.
 *
 * - les pages ne s'affichent pas dans le cadre d'un autre site (piège au clic sur la connexion) ;
 * - le navigateur ne devine pas le type d'un fichier (un fichier envoyé ne s'exécute pas comme une page) ;
 * - l'adresse complète des pages n'est pas transmise aux autres sites.
 */
class AjouterEnTetesDeSecurite
{
    /**
     * @var array<string, string>
     */
    public const EN_TETES = [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::EN_TETES as $nom => $valeur) {
            if (! $response->headers->has($nom)) {
                $response->headers->set($nom, $valeur);
            }
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
