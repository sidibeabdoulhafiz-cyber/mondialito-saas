<?php

namespace App\Models;

use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Thème graphique d'une édition (repris de Mondialito Sports) : images du graphiste posées par le site (cadre autour des
 * écussons, symbole entre les équipes, élément tournant, décors d'angle). Sans image, l'affichage par défaut reste.
 */
#[Fillable(['nom', 'cadre_logo', 'cadre_marge', 'symbole_vs', 'element_tournant', 'decor_gauche', 'decor_droite'])]
class ThemeTournoi extends Model
{
    use ADesImages, AppartientAOrganisation;

    private const COLONNES_IMAGES = ['cadre_logo', 'symbole_vs', 'element_tournant', 'decor_gauche', 'decor_droite'];

    protected $table = 'themes_tournoi';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['cadre_marge' => 'integer'];
    }

    /**
     * @return HasMany<Tournoi, $this>
     */
    public function tournois(): HasMany
    {
        return $this->hasMany(Tournoi::class);
    }
}
