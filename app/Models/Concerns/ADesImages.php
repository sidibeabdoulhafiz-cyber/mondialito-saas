<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Storage;

/**
 * Images d'un élément (repris de Mondialito Sports : NettoieImages) : le fichier est effacé quand l'image est remplacée ou
 * retirée, et quand l'élément est supprimé. Le modèle déclare ses colonnes dans COLONNES_IMAGES.
 */
trait ADesImages
{
    public static function bootADesImages(): void
    {
        static::updated(function (self $modele): void {
            foreach (static::COLONNES_IMAGES as $colonne) {
                if ($modele->wasChanged($colonne) && filled($ancienne = $modele->getOriginal($colonne))) {
                    Storage::disk('public')->delete($ancienne);
                }
            }
        });

        static::deleted(function (self $modele): void {
            foreach (static::COLONNES_IMAGES as $colonne) {
                if (filled($modele->getAttribute($colonne))) {
                    Storage::disk('public')->delete($modele->getAttribute($colonne));
                }
            }
        });
    }

    public function urlImage(string $colonne = 'image'): ?string
    {
        return filled($this->getAttribute($colonne)) ? Storage::disk('public')->url($this->getAttribute($colonne)) : null;
    }
}
