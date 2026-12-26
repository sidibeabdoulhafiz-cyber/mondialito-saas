<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde quelques secondes une page publique très lue : un jour de finale, mille visiteurs demandent la même page, qui
 * n'est alors calculée qu'une fois. Les jetons propres à chaque visiteur sont retirés avant de la garder.
 */
class MemoriserLaPage
{
    private const NONCE = '%%nonce%%';

    private const JETON = '%%jeton%%';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $duree = (int) config('app.memoire_pages_publiques');

        if ($duree <= 0 || ! $request->isMethod('GET') || $request->getQueryString() !== null || $request->user() || $this->aUnMessage($request)) {
            return $next($request);
        }

        $cle = 'page:'.sha1($request->getSchemeAndHttpHost().$request->getPathInfo());

        if ($page = Cache::get($cle)) {
            return $this->servir($page);
        }

        try {
            // Un seul visiteur calcule la page ; les autres attendent la sienne.
            return Cache::lock($cle.':calcul', 10)->block(5, function () use ($cle, $duree, $request, $next): Response {
                if ($page = Cache::get($cle)) {
                    return $this->servir($page);
                }

                $reponse = $next($request);

                if ($reponse->getStatusCode() === 200 && str_contains((string) $reponse->headers->get('Content-Type', 'text/html'), 'text/html')) {
                    Cache::put($cle, str_replace([(string) Vite::cspNonce(), csrf_token()], [self::NONCE, self::JETON], (string) $reponse->getContent()), $duree);
                }

                return $reponse;
            });
        } catch (LockTimeoutException) {
            return $next($request);
        }
    }

    private function servir(string $page): Response
    {
        return response(str_replace([self::NONCE, self::JETON], [(string) Vite::cspNonce(), csrf_token()], $page));
    }

    /**
     * Un message ou une erreur de formulaire ne concerne qu'un visiteur.
     */
    private function aUnMessage(Request $request): bool
    {
        return $request->hasSession() && ($request->session()->get('_flash.old', []) !== [] || $request->session()->has('errors'));
    }
}
