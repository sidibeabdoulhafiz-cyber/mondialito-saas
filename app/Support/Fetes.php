<?php

namespace App\Support;

use App\Models\Organisation;

/**
 * Décors de fête de l'accueil d'une organisation (repris de Mondialito Sports), réglés dans son profil :
 * « auto » (aux dates habituelles), « oui » (toujours) ou « non » (jamais).
 */
final class Fetes
{
    public const MODES = ['auto', 'oui', 'non'];

    /**
     * Décor à afficher maintenant, ou aucun. Le Nouvel An passe avant Noël.
     *
     * @return 'nouvel-an'|'noel'|null
     */
    public static function enCours(Organisation $organisation): ?string
    {
        // Feuille de style absente du dossier web : sans elle, les dessins s'étaleraient dans la page.
        if (! is_file(public_path('css/fetes.css'))) {
            return null;
        }

        $jour = (int) now()->format('md');

        return match (true) {
            self::affiche($organisation->decor_nouvel_an, $jour >= 101 && $jour <= 107) => 'nouvel-an',
            self::affiche($organisation->decor_noel, $jour >= 1215 && $jour <= 1231) => 'noel',
            default => null,
        };
    }

    /**
     * Année à souhaiter : l'année suivante si le décor est activé en fin d'année.
     */
    public static function annee(): int
    {
        return now()->year + (now()->month >= 7 ? 1 : 0);
    }

    private static function affiche(?string $mode, bool $dansLesDates): bool
    {
        return match ($mode) {
            'oui' => true,
            'non' => false,
            default => $dansLesDates,
        };
    }
}
