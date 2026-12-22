<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;

/**
 * Politique de sécurité du contenu (CSP, cahier des charges « Sécurité ») : le navigateur n'exécute que nos scripts.
 *
 * - Un script écrit dans une page doit porter le jeton de la réponse : nonce="{{ Vite::cspNonce() }}". Les attributs
 *   onclick="…" sont donc bloqués.
 * - Les espaces de gestion (Livewire et Alpine) ont besoin d'évaluer du code ; les pages publiques, jamais.
 */
final class PolitiqueDeContenu
{
    public static function pour(Request $request): string
    {
        $espaceDeGestion = $request->routeIs('filament.*');
        // Les fichiers envoyés (logos, photos) sont servis par le domaine principal, pas par le sous-domaine.
        $origines = array_values(array_unique(array_filter([self::origine(config('app.url')), self::origine(Storage::disk('public')->url('/'))])));
        $vite = self::serveurVite();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-".Vite::cspNonce()."'", ...($espaceDeGestion ? ["'unsafe-eval'"] : []), ...$vite],
            'style-src' => ["'self'", "'unsafe-inline'", ...$vite],
            // ui-avatars.com : initiales des comptes et organisations dans les espaces Filament. Pages publiques : un
            // article peut contenir une image d'un autre site.
            'img-src' => ["'self'", 'data:', 'blob:', ...$origines, $espaceDeGestion ? 'https://ui-avatars.com' : 'https:', ...$vite],
            'font-src' => ["'self'", 'data:', ...$vite],
            'connect-src' => ["'self'", 'blob:', ...$origines, ...self::direct(), ...$vite, ...array_map(fn (string $origine): string => preg_replace('/^http/', 'ws', $origine), $vite)],
            'worker-src' => ["'self'", 'blob:'],
            'media-src' => ["'self'", 'blob:', ...$origines],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'", ...$origines],
            'frame-ancestors' => ["'self'"],
        ];

        return collect($directives)->map(fn (array $sources, string $directive): string => $directive.' '.implode(' ', $sources))->implode('; ');
    }

    /**
     * Serveur des scores en direct (Reverb).
     *
     * @return list<string>
     */
    private static function direct(): array
    {
        $options = config('broadcasting.connections.reverb.options');

        if (blank($options['host'] ?? null)) {
            return [];
        }

        return [($options['useTLS'] ? 'wss' : 'ws').'://'.$options['host'].':'.$options['port']];
    }

    /**
     * Serveur de développement (npm run dev), jamais présent en ligne.
     *
     * @return list<string>
     */
    private static function serveurVite(): array
    {
        return Vite::isRunningHot() ? array_filter([self::origine(trim((string) file_get_contents(Vite::hotFile())))]) : [];
    }

    private static function origine(?string $url): ?string
    {
        $parties = parse_url((string) $url);

        return isset($parties['scheme'], $parties['host'])
            ? $parties['scheme'].'://'.$parties['host'].(isset($parties['port']) ? ':'.$parties['port'] : '')
            : null;
    }
}
