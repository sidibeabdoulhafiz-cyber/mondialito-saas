<?php

namespace App\Support;

use App\Models\Organisation;
use App\Models\Reglage;
use GdImage;

/**
 * Mention de la plateforme sur tout ce qui sort d'un espace dont le forfait la garde : pages, fiches, affiches, e-mails
 * et messages partagés. Son texte se règle dans la console.
 */
final class Filigrane
{
    public static function pour(?Organisation $organisation): ?string
    {
        return $organisation === null || $organisation->afficheLaMentionPlateforme() ? (string) Reglage::lire('mention') : null;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    public static function surImage(GdImage $im, ?Organisation $organisation, int $taille, array $rgb, int $x, int $y, string $ancre = 'g', float $opacite = 0.75): void
    {
        if ($mention = self::pour($organisation)) {
            Gd::texte($im, $mention, $taille, 700, $rgb, $x, $y, $ancre, $opacite);
        }
    }

    /**
     * Texte à partager (WhatsApp).
     */
    public static function message(string $texte, ?Organisation $organisation): string
    {
        $mention = self::pour($organisation);

        return $mention ? $texte."\n\n".$mention : $texte;
    }
}
