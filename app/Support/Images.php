<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Images envoyées par les organisations et les présidents : le fichier n'est jamais gardé tel quel. Il est réduit et
 * réenregistré, ce qui efface ce qui s'y cache (position GPS, script).
 */
final class Images
{
    private const PIXELS_MAXIMUM = 25_000_000;

    /**
     * @param  int  $cote  plus grand côté, en pixels
     * @return string chemin sur le disque public
     *
     * @throws ValidationException
     */
    public static function enregistrer(UploadedFile $fichier, string $dossier, int $cote, string $champ = 'image'): string
    {
        $contenu = (string) $fichier->get();
        $taille = @getimagesizefromstring($contenu);

        if ($taille && $taille[0] * $taille[1] > self::PIXELS_MAXIMUM) {
            throw ValidationException::withMessages([$champ => 'Cette image est trop grande : 25 millions de points au plus.']);
        }

        $image = $taille ? @imagecreatefromstring($contenu) : false;

        if (! $image) {
            throw ValidationException::withMessages([$champ => 'Cette image est illisible. Essayez-en une autre.']);
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $image = self::reduire(self::redresser($image, $contenu, $taille[2]), $cote);
        $transparente = self::estTransparente($image);
        $chemin = trim($dossier, '/').'/'.Str::random(32).($transparente ? '.png' : '.jpg');
        ob_start();
        $transparente ? imagepng($image, null, 9) : imagejpeg($image, null, 82);
        Storage::disk('public')->put($chemin, (string) ob_get_clean(), 'public');

        return $chemin;
    }

    /**
     * Une photo de téléphone est souvent couchée, avec une note qui dit de la redresser : la note disparaît ici.
     */
    private static function redresser(GdImage $image, string $contenu, int $type): GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }

        $sens = @exif_read_data('data://image/jpeg;base64,'.base64_encode($contenu))['Orientation'] ?? 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$sens] ?? 0;

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    private static function reduire(GdImage $image, int $cote): GdImage
    {
        [$largeur, $hauteur] = [imagesx($image), imagesy($image)];
        $rapport = min(1, $cote / max($largeur, $hauteur));
        $reduite = imagecreatetruecolor(max(1, (int) round($largeur * $rapport)), max(1, (int) round($hauteur * $rapport)));
        imagealphablending($reduite, false);
        imagesavealpha($reduite, true);
        imagecopyresampled($reduite, $image, 0, 0, 0, 0, imagesx($reduite), imagesy($reduite), $largeur, $hauteur);

        return $reduite;
    }

    private static function estTransparente(GdImage $image): bool
    {
        $pas = max(1, intdiv(max(imagesx($image), imagesy($image)), 200));

        for ($y = 0; $y < imagesy($image); $y += $pas) {
            for ($x = 0; $x < imagesx($image); $x += $pas) {
                if ((imagecolorat($image, $x, $y) >> 24 & 0x7F) > 8) {
                    return true;
                }
            }
        }

        return false;
    }
}
