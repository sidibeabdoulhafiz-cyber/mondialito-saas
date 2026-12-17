<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Petits outils de dessin GD pour les visuels de partage (couleurs Mondialito, police Barlow embarquée).
 * Aucune dépendance : GD avec FreeType suffit (présent dans les installations PHP courantes).
 */
final class Gd
{
    public const NAVY = [0, 10, 103];

    public const BLEU = [12, 0, 255];

    public const JAUNE = [254, 245, 3];

    public const BLANC = [255, 255, 255];

    public const AMBRE = [251, 191, 36];

    public static function disponible(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagettftext');
    }

    public static function police(int $graisse): string
    {
        return resource_path('fonts/Barlow-'.(in_array($graisse, [500, 700, 800], true) ? $graisse : 700).'.ttf');
    }

    public static function toile(int $l, int $h): GdImage
    {
        $im = imagecreatetruecolor($l, $h);
        imagealphablending($im, true);
        imagesavealpha($im, true);

        return $im;
    }

    public static function c(GdImage $im, array $rgb, float $opacite = 1.0): int
    {
        return imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], (int) round(127 * (1 - max(0, min(1, $opacite)))));
    }

    /** Fond Mondialito : dégradé diagonal bleu nuit → bleu électrique, avec deux bandes jaunes discrètes. */
    public static function fondMarque(GdImage $im): void
    {
        $l = imagesx($im);
        $h = imagesy($im);
        for ($y = 0; $y < $h; $y += 2) {
            $t = $y / $h;
            imagefilledrectangle($im, 0, $y, $l, $y + 1, self::c($im, self::melange(self::BLEU, self::NAVY, min(1, 0.35 + $t * 0.9))));
        }
        // Halo bleu en haut à droite
        for ($r = (int) ($l * 0.7); $r > 0; $r -= 6) {
            imagefilledellipse($im, (int) ($l * 0.95), (int) (-$h * 0.05), $r * 2, $r * 2, self::c($im, self::BLEU, 0.012));
        }
    }

    /**
     * Fond aux couleurs d'une organisation : dégradé de sa couleur vers une teinte très sombre de la même couleur.
     *
     * @param  array{0: int, 1: int, 2: int}  $couleur
     */
    public static function fondCouleur(GdImage $im, array $couleur): void
    {
        $l = imagesx($im);
        $h = imagesy($im);
        $sombre = self::sombre($couleur);

        for ($y = 0; $y < $h; $y += 2) {
            imagefilledrectangle($im, 0, $y, $l, $y + 1, self::c($im, self::melange($couleur, $sombre, min(1, 0.45 + ($y / $h) * 0.8))));
        }
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $couleur
     * @return array{0: int, 1: int, 2: int}
     */
    public static function sombre(array $couleur): array
    {
        return self::melange($couleur, [8, 10, 20], 0.82);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** Deux fines bandes jaunes en biais, en bas à gauche (signature graphique). */
    public static function bandes(GdImage $im): void
    {
        $h = imagesy($im);
        $e = (int) round($h * 0.018);
        foreach ([[0, 0.55], [(int) ($e * 2.6), 0.25]] as [$dx, $op]) {
            $x0 = -40 + $dx;
            imagefilledpolygon($im, [$x0, $h, $x0 + $e * 2, $h, $x0 + $e * 2 + (int) ($h * 0.35), (int) ($h * 0.65), $x0 + (int) ($h * 0.35), (int) ($h * 0.65)], self::c($im, self::JAUNE, $op));
        }
    }

    public static function melange(array $a, array $b, float $t): array
    {
        return [(int) ($a[0] + ($b[0] - $a[0]) * $t), (int) ($a[1] + ($b[1] - $a[1]) * $t), (int) ($a[2] + ($b[2] - $a[2]) * $t)];
    }

    /** Image du disque « public » (chemin relatif) ou d'un chemin absolu, ou null si illisible. */
    public static function charger(?string $chemin): ?GdImage
    {
        if (blank($chemin)) {
            return null;
        }
        $fichier = is_file($chemin) ? $chemin : Storage::disk('public')->path(ltrim($chemin, '/'));
        if (! is_file($fichier) || filesize($fichier) > 15 * 1024 * 1024) {
            return null;
        }
        $im = @imagecreatefromstring((string) file_get_contents($fichier));
        if (! $im) {
            return null;
        }
        if (! imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }
        imagealphablending($im, true);
        imagesavealpha($im, true);

        return $im;
    }

    /** Copie $src en « cover » dans le rectangle (x, y, l, h) de $dst. $hautBas : 0 = haut, 0.5 = centre. */
    public static function couvrir(GdImage $dst, GdImage $src, int $x, int $y, int $l, int $h, float $hautBas = 0.5): void
    {
        $sl = imagesx($src);
        $sh = imagesy($src);
        $ratio = max($l / $sl, $h / $sh);
        $cl = (int) round($l / $ratio);
        $ch = (int) round($h / $ratio);
        imagecopyresampled($dst, $src, $x, $y, (int) (($sl - $cl) / 2), (int) (($sh - $ch) * $hautBas), $l, $h, $cl, $ch);
    }

    /** Copie $src « contenu » (sans rognage) centré en bas du rectangle : idéal pour un joueur détouré. */
    public static function contenir(GdImage $dst, GdImage $src, int $x, int $y, int $l, int $h): void
    {
        $ratio = min($l / imagesx($src), $h / imagesy($src));
        $nl = (int) (imagesx($src) * $ratio);
        $nh = (int) (imagesy($src) * $ratio);
        imagecopyresampled($dst, $src, $x + (int) (($l - $nl) / 2), $y + $h - $nh, 0, 0, $nl, $nh, imagesx($src), imagesy($src));
    }

    /** Voile vertical : opacité de $de (haut) à $a (bas) sur la zone. */
    public static function voile(GdImage $im, int $x, int $y, int $l, int $h, array $rgb, float $de, float $a): void
    {
        imagealphablending($im, true);
        for ($i = 0; $i < $h; $i += 2) {
            imagefilledrectangle($im, $x, $y + $i, $x + $l, $y + $i + 1, self::c($im, $rgb, $de + ($a - $de) * ($i / max(1, $h))));
        }
    }

    /** Voile horizontal : opacité de $de (gauche) à $a (droite). */
    public static function voileH(GdImage $im, int $x, int $y, int $l, int $h, array $rgb, float $de, float $a): void
    {
        for ($i = 0; $i < $l; $i += 2) {
            imagefilledrectangle($im, $x + $i, $y, $x + $i + 1, $y + $h, self::c($im, $rgb, $de + ($a - $de) * ($i / max(1, $l))));
        }
    }

    public static function largeur(string $texte, int $taille, int $graisse): int
    {
        $b = imagettfbbox($taille, 0, self::police($graisse), $texte);

        return abs($b[2] - $b[0]);
    }

    /** Écrit un texte ; $ancre : g (gauche), c (centre), d (droite). $y = ligne de base. Retourne la largeur. */
    public static function texte(GdImage $im, string $texte, int $taille, int $graisse, array $rgb, int $x, int $y, string $ancre = 'g', float $opacite = 1.0): int
    {
        $w = self::largeur($texte, $taille, $graisse);
        $x = match ($ancre) {
            'c' => $x - (int) ($w / 2), 'd' => $x - $w, default => $x
        };
        imagettftext($im, $taille, 0, $x, $y, self::c($im, $rgb, $opacite), self::police($graisse), $texte);

        return $w;
    }

    /** Taille de police la plus grande (≤ $max) pour tenir en $largeur, sans descendre sous $min. */
    public static function ajuster(string $texte, int $largeur, int $max, int $min, int $graisse): int
    {
        for ($t = $max; $t > $min; $t -= 2) {
            if (self::largeur($texte, $t, $graisse) <= $largeur) {
                return $t;
            }
        }

        return $min;
    }

    /** Découpe un texte en lignes de largeur max ; la dernière ligne est coupée avec « … » au-delà de $maxLignes. */
    public static function lignes(string $texte, int $taille, int $graisse, int $largeur, int $maxLignes): array
    {
        // Les nombres restent groupés (« 3 000 ») : espace insécable fine entre chiffres
        $texte = preg_replace('/(\d) (\d{3})\b/u', "$1\u{00A0}$2", trim($texte));
        $mots = preg_split('/[ \t\r\n]+/', $texte) ?: [];
        $lignes = [];
        $cour = '';
        foreach ($mots as $mot) {
            $essai = $cour === '' ? $mot : $cour.' '.$mot;
            if (self::largeur($essai, $taille, $graisse) <= $largeur || $cour === '') {
                $cour = $essai;
            } else {
                $lignes[] = $cour;
                $cour = $mot;
            }
        }
        if ($cour !== '') {
            $lignes[] = $cour;
        }
        if (count($lignes) > $maxLignes) {
            $lignes = array_slice($lignes, 0, $maxLignes);
            $der = $lignes[$maxLignes - 1];
            while ($der !== '' && self::largeur($der.'…', $taille, $graisse) > $largeur) {
                $der = mb_substr($der, 0, -1);
            }
            $lignes[$maxLignes - 1] = rtrim($der, ' ,.;:').'…';
        }

        return $lignes;
    }

    /** Pastille arrondie avec texte centré. Retourne la largeur de la pastille. */
    public static function pastille(GdImage $im, string $texte, int $taille, int $graisse, array $fond, array $encre, int $x, int $y, string $ancre = 'g', float $opaciteFond = 1.0): int
    {
        $px = (int) ($taille * 0.9);
        $h = (int) ($taille * 2.1);
        $w = self::largeur($texte, $taille, $graisse) + 2 * $px;
        $x = match ($ancre) {
            'c' => $x - (int) ($w / 2), 'd' => $x - $w, default => $x
        };
        self::rectArrondi($im, $x, $y, $w, $h, (int) ($h / 2), self::c($im, $fond, $opaciteFond));
        self::texte($im, $texte, $taille, $graisse, $encre, $x + $px, $y + (int) ($h / 2 + $taille * 0.5));

        return $w;
    }

    /** Carte translucide à coins ronds (sans double opacité aux coins) : $rgb mélangé à $pourcent % avec le fond. */
    public static function carteTranslucide(GdImage $im, int $x, int $y, int $w, int $h, int $r, array $rgb, int $pourcent): void
    {
        $zone = imagecreatetruecolor($w, $h);
        imagecopy($zone, $im, 0, 0, $x, $y, $w, $h);
        $teinte = imagecreatetruecolor($w, $h);
        imagecopy($teinte, $im, 0, 0, $x, $y, $w, $h);
        self::rectArrondi($teinte, 0, 0, $w, $h, $r, imagecolorallocate($teinte, ...$rgb));
        imagecopymerge($zone, $teinte, 0, 0, 0, 0, $w, $h, $pourcent);
        imagecopy($im, $zone, $x, $y, 0, 0, $w, $h);
    }

    public static function rectArrondi(GdImage $im, int $x, int $y, int $w, int $h, int $r, int $couleur): void
    {
        $r = min($r, (int) ($w / 2), (int) ($h / 2));
        imagefilledrectangle($im, $x + $r, $y, $x + $w - $r, $y + $h, $couleur);
        imagefilledrectangle($im, $x, $y + $r, $x + $r - 1, $y + $h - $r, $couleur);
        imagefilledrectangle($im, $x + $w - $r + 1, $y + $r, $x + $w, $y + $h - $r, $couleur);
        foreach ([[$x + $r, $y + $r], [$x + $w - $r, $y + $r], [$x + $r, $y + $h - $r], [$x + $w - $r, $y + $h - $r]] as [$cx, $cy]) {
            imagefilledarc($im, $cx, $cy, $r * 2, $r * 2, 0, 360, $couleur, IMG_ARC_PIE);
        }
    }

    /** Pastille ronde : logo rogné en cercle sur fond blanc, ou initiales sur une teinte stable. */
    public static function rond(GdImage $im, ?string $logo, string $nom, int $cx, int $cy, int $d, ?array $anneau = self::JAUNE): void
    {
        if ($anneau) {
            imagefilledellipse($im, $cx, $cy, $d + 12, $d + 12, self::c($im, $anneau));
        }
        imagefilledellipse($im, $cx, $cy, $d, $d, self::c($im, self::BLANC));
        $src = self::charger($logo);
        if ($src) {
            $carre = self::toile($d, $d);
            imagefill($carre, 0, 0, imagecolorallocatealpha($carre, 255, 255, 255, 0));
            $marge = (int) ($d * 0.12);
            // Logo entier (pas rogné) dans le cercle, avec une petite marge
            $ratio = min(($d - 2 * $marge) / imagesx($src), ($d - 2 * $marge) / imagesy($src));
            $nl = (int) (imagesx($src) * $ratio);
            $nh = (int) (imagesy($src) * $ratio);
            imagecopyresampled($carre, $src, (int) (($d - $nl) / 2), (int) (($d - $nh) / 2), 0, 0, $nl, $nh, imagesx($src), imagesy($src));
            self::masqueRond($carre);
            imagecopy($im, $carre, $cx - (int) ($d / 2), $cy - (int) ($d / 2), 0, 0, $d, $d);

            return;
        }
        $teintes = [[[232, 235, 255], self::NAVY], [[255, 249, 184], [61, 58, 0]], [[221, 243, 255], [0, 70, 107]], [[237, 231, 255], [59, 31, 143]], [[227, 246, 236], [17, 85, 58]], [[255, 232, 222], [122, 42, 10]]];
        [$fond, $encre] = $teintes[crc32($nom) % count($teintes)];
        imagefilledellipse($im, $cx, $cy, $d, $d, self::c($im, $fond));
        $ini = self::initiales($nom);
        $t = (int) ($d * 0.34);
        self::texte($im, $ini, $t, 800, $encre, $cx, $cy + (int) ($t * 0.36), 'c');
    }

    public static function initiales(string $nom): string
    {
        $mots = preg_split('/[\s\-]+/u', trim(preg_replace('/^(FC|AS|ASC|US|ES|JS|SC)\s+/iu', '', $nom))) ?: [];

        return collect($mots)->filter()->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('') ?: '?';
    }

    /** Rend transparent tout ce qui est hors du cercle inscrit (bord adouci). */
    public static function masqueRond(GdImage $im): void
    {
        imagealphablending($im, false);
        $d = imagesx($im);
        $r = $d / 2;
        for ($y = 0; $y < $d; $y++) {
            for ($x = 0; $x < $d; $x++) {
                $dist = sqrt(($x - $r + 0.5) ** 2 + ($y - $r + 0.5) ** 2);
                if ($dist > $r - 1) {
                    $rgba = imagecolorat($im, $x, $y);
                    $a = $dist >= $r ? 127 : max(($rgba >> 24) & 0x7F, (int) (127 * ($dist - $r + 1)));
                    imagesetpixel($im, $x, $y, ($rgba & 0xFFFFFF) | ($a << 24));
                }
            }
        }
        imagealphablending($im, true);
    }

    /**
     * Papier blanc à petits carreaux (filigrane très léger, comme un cahier) : traits fins tous les $pas pixels,
     * traits un peu plus marqués toutes les $majeur cases.
     */
    public static function papier(GdImage $im, int $pas = 16, int $majeur = 5): void
    {
        $l = imagesx($im);
        $h = imagesy($im);
        imagefilledrectangle($im, 0, 0, $l, $h, self::c($im, self::BLANC));
        $fin = self::c($im, [0, 10, 103], 0.045);
        $fort = self::c($im, [0, 10, 103], 0.085);
        for ($i = 0, $x = 0; $x < $l; $x += $pas, $i++) {
            imageline($im, $x, 0, $x, $h, $i % $majeur === 0 ? $fort : $fin);
        }
        for ($i = 0, $y = 0; $y < $h; $y += $pas, $i++) {
            imageline($im, 0, $y, $l, $y, $i % $majeur === 0 ? $fort : $fin);
        }
    }

    /** Logo Mondialito sombre (pour fond clair), hauteur $h. */
    public static function logoNoir(GdImage $im, int $x, int $y, int $h, bool $centre = false): void
    {
        $src = self::charger(public_path('images/logo-noir.png'));
        if (! $src) {
            return;
        }
        $l = (int) (imagesx($src) * $h / imagesy($src));
        imagecopyresampled($im, $src, $centre ? $x - (int) ($l / 2) : $x, $y, 0, 0, $l, $h, imagesx($src), imagesy($src));
    }

    /** Logo Mondialito blanc, hauteur $h, ancré en haut à gauche (ou centré si $centre). */
    public static function logo(GdImage $im, int $x, int $y, int $h, bool $centre = false): void
    {
        $src = self::charger(public_path('images/logo-blanc.png'));
        if (! $src) {
            return;
        }
        $l = (int) (imagesx($src) * $h / imagesy($src));
        imagecopyresampled($im, $src, $centre ? $x - (int) ($l / 2) : $x, $y, 0, 0, $l, $h, imagesx($src), imagesy($src));
    }

    public static function png(GdImage $im): string
    {
        ob_start();
        imagepng($im, null, 6);

        return (string) ob_get_clean();
    }

    public static function jpeg(GdImage $im, int $qualite = 88): string
    {
        $fond = imagecreatetruecolor(imagesx($im), imagesy($im));
        imagefill($fond, 0, 0, imagecolorallocate($fond, ...self::NAVY));
        imagecopy($fond, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
        ob_start();
        imagejpeg($fond, null, $qualite);

        return (string) ob_get_clean();
    }
}
