<?php

namespace App\Support\Affiches;

/**
 * Une affiche A4 à imprimer demande plus de mémoire qu'une page : la limite monte à 512 Mo si elle est plus basse.
 */
final class Memoire
{
    public static function prevoir(): void
    {
        $limite = ini_get('memory_limit');

        if ($limite !== '-1' && ini_parse_quantity((string) $limite) < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }
    }
}
