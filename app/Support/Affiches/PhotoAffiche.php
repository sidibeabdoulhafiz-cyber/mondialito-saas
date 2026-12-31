<?php

namespace App\Support\Affiches;

use App\Support\Gd;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Prépare la photo d'un joueur pour le studio : remise à l'endroit, ramenée à une taille utile, transparence gardée.
 */
final class PhotoAffiche
{
    public const COTE_MIN = 700;

    private const COTE_MAX = 2600;

    private const PIXELS_MAX = 26_000_000;

    /**
     * @throws ValidationException
     */
    public static function ranger(UploadedFile $fichier): string
    {
        $dimensions = @getimagesize($fichier->getRealPath());

        if (! $dimensions || ! in_array($dimensions[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['photos' => 'Envoyez une photo JPEG, PNG ou WebP.']);
        }

        if (min($dimensions[0], $dimensions[1]) < self::COTE_MIN) {
            throw ValidationException::withMessages(['photos' => 'Photo trop petite : '.self::COTE_MIN.' pixels au moins de chaque côté, sinon l’affiche sera floue.']);
        }

        if ($dimensions[0] * $dimensions[1] > self::PIXELS_MAX) {
            throw ValidationException::withMessages(['photos' => 'Photo trop grande : 26 millions de pixels au plus.']);
        }

        Memoire::prevoir();
        $photo = Gd::charger($fichier->getRealPath());

        if (! $photo) {
            throw ValidationException::withMessages(['photos' => 'Cette photo ne s’ouvre pas. Essayez-en une autre.']);
        }

        $photo = self::redresser($photo, $fichier->getRealPath(), $dimensions[2]);
        $echelle = min(1, self::COTE_MAX / max(imagesx($photo), imagesy($photo)));

        if ($echelle < 1) {
            $petite = Gd::toile((int) (imagesx($photo) * $echelle), (int) (imagesy($photo) * $echelle));
            imagealphablending($petite, false);
            imagefill($petite, 0, 0, imagecolorallocatealpha($petite, 0, 0, 0, 127));
            imagecopyresampled($petite, $photo, 0, 0, 0, 0, imagesx($petite), imagesy($petite), imagesx($photo), imagesy($photo));
            $photo = $petite;
        }

        // Réenregistrer l'image retire aussi ses données cachées (lieu, appareil).
        ob_start();
        self::estDetouree($photo) ? imagepng($photo, null, 6) : imagejpeg($photo, null, 90);
        $chemin = 'affiches/'.Str::lower((string) Str::ulid());
        Storage::disk('local')->put($chemin, (string) ob_get_clean());

        return $chemin;
    }

    /**
     * Photo remise à l'endroit, ou null si elle ne s'ouvre pas ou si elle est trop grande.
     */
    public static function ouvrir(string $chemin): ?GdImage
    {
        $dimensions = is_file($chemin) ? @getimagesize($chemin) : false;

        if (! $dimensions || $dimensions[0] * $dimensions[1] > self::PIXELS_MAX) {
            return null;
        }

        $photo = Gd::charger($chemin);

        return $photo ? self::redresser($photo, $chemin, $dimensions[2]) : null;
    }

    /**
     * Fond transparent : au moins deux des coins hauts et milieux de côté sont vides.
     */
    public static function estDetouree(GdImage $photo): bool
    {
        [$l, $h] = [imagesx($photo) - 1, imagesy($photo) - 1];
        $vides = array_filter([[0, 0], [$l, 0], [0, intdiv($h, 3)], [$l, intdiv($h, 3)]], fn (array $point): bool => ((imagecolorat($photo, ...$point) >> 24) & 0x7F) > 110);

        return count($vides) >= 2;
    }

    private static function redresser(GdImage $photo, string $chemin, int $type): GdImage
    {
        $sens = $type === IMAGETYPE_JPEG && function_exists('exif_read_data') ? (int) ((@exif_read_data($chemin) ?: [])['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$sens] ?? 0;

        return $angle === 0 ? $photo : (imagerotate($photo, $angle, 0) ?: $photo);
    }
}
