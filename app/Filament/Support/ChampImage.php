<?php

namespace App\Filament\Support;

use App\Support\Images;
use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;

/**
 * Champ d'image, réglé une fois pour toutes (repris de Mondialito Sports) : recadrage facultatif, image réduite dans le
 * navigateur avant l'envoi puis réenregistrée par le serveur. L'ancien fichier est effacé par App\Models\Concerns\ADesImages.
 */
final class ChampImage
{
    public const TAILLE_MAX_KO = 3072;

    /**
     * Photo ou affiche : rapport libre.
     */
    public static function paysage(string $nom, string $dossier): FileUpload
    {
        return self::base($nom, $dossier, 1600)->imageEditorAspectRatioOptions(['16:9', '4:3', '1:1', null]);
    }

    /**
     * Logo ou portrait.
     */
    public static function carre(string $nom, string $dossier): FileUpload
    {
        return self::base($nom, $dossier, 600)->imageEditorAspectRatioOptions(['1:1', null]);
    }

    private static function base(string $nom, string $dossier, int $cote): FileUpload
    {
        return FileUpload::make($nom)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->disk('public')->directory($dossier)->visibility('public')
            ->maxSize(self::TAILLE_MAX_KO)
            ->imageEditor()
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth((string) $cote)
            ->automaticallyResizeImagesToHeight((string) $cote)
            ->automaticallyUpscaleImagesWhenResizing(false)
            ->saveUploadedFileUsing(fn (FileUpload $component, UploadedFile $file): string => Images::enregistrer($file, $dossier, $cote, $component->getStatePath()))
            ->helperText('JPG, PNG ou WebP, 3 Mo au plus. Le crayon permet de recadrer.');
    }
}
