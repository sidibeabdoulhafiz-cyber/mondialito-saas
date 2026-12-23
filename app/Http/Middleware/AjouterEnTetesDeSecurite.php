<?php

namespace App\Http\Middleware;

use App\Support\PolitiqueDeContenu;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité envoyés avec chaque réponse.
 *
 * - les pages ne s'affichent pas dans le cadre d'un autre site (piège au clic sur la connexion) ;
 * - le navigateur ne devine pas le type d'un fichier (un fichier envoyé ne s'exécute pas comme une page) ;
 * - seuls nos scripts s'exécutent dans les pages (voir PolitiqueDeContenu) ;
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
        // Jeton de la politique de contenu : Vite, Livewire et Filament le posent d'eux-mêmes sur leurs scripts.
        Vite::useCspNonce();
        $response = $next($request);

        foreach (self::EN_TETES as $nom => $valeur) {
            // La caméra ne s'ouvre que sur les pages qui scannent les billets et licences.
            if ($nom === 'Permissions-Policy' && $request->routeIs('filament.organisateur.pages.controle', 'controle.hors-ligne')) {
                $valeur = str_replace('camera=()', 'camera=(self)', $valeur);
            }

            if (! $response->headers->has($nom)) {
                $response->headers->set($nom, $valeur);
            }
        }

        if ($this->estUnePage($response)) {
            $response->headers->set('Content-Security-Policy', PolitiqueDeContenu::pour($request));
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /**
     * Pages HTML seulement ; la page d'erreur détaillée de Laravel (en développement) a ses propres scripts.
     */
    private function estUnePage(Response $response): bool
    {
        return str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && ! (config('app.debug') && $response->isServerError());
    }
}
