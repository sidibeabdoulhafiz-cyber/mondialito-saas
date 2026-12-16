<?php

namespace App\Support;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

/** QR code en image PNG, pour les e-mails (les messageries n'affichent pas les QR en SVG). */
final class QrPng
{
    public static function disponible(): bool
    {
        return extension_loaded('gd');
    }

    /** Image PNG, ou null si l'extension GD de PHP manque (l'e-mail garde alors le lien vers le billet). */
    public static function donnees(string $texte, int $taille = 360): ?string
    {
        if (! self::disponible()) {
            return null;
        }
        try {
            return (new Writer(new GDLibRenderer($taille, 2)))->writeString($texte);
        } catch (\Throwable) {
            return null;
        }
    }
}
