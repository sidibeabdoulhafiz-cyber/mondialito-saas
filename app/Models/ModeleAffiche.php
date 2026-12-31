<?php

namespace App\Models;

use App\Enums\TypeAffiche;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle du catalogue d'affiches, tenu par la plateforme : sa mise en page, son fond, les affiches et les forfaits où il sert.
 */
#[Fillable(['nom', 'composition', 'decor', 'image', 'teinte', 'est_clair', 'types', 'forfaits', 'est_actif', 'ordre'])]
class ModeleAffiche extends Model
{
    /** Mises en page : chacune dessine toutes les affiches à sa façon. */
    public const COMPOSITIONS = ['officiel' => 'Officiel', 'grand-titre' => 'Grand titre', 'diagonale' => 'Diagonale', 'billet' => 'Billet', 'stade' => 'Stade'];

    public const DECORS = ['propre' => 'Fond de la mise en page', 'geometrie' => 'Géométrique', 'rayures' => 'Rayures', 'arcs' => 'Arcs', 'vagues' => 'Vagues', 'image' => 'Image du graphiste'];

    protected $table = 'modeles_affiche';

    /** @var array<string, mixed> */
    protected $attributes = ['composition' => 'officiel', 'decor' => 'propre', 'teinte' => 60, 'est_clair' => false, 'est_actif' => true, 'ordre' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['types' => 'array', 'forfaits' => 'array', 'est_clair' => 'boolean', 'est_actif' => 'boolean', 'teinte' => 'integer', 'ordre' => 'integer'];
    }

    /**
     * Modèles que cette organisation peut choisir pour ce type d'affiche.
     *
     * @return Collection<int, ModeleAffiche>
     */
    public static function ouverts(Organisation $organisation, ?TypeAffiche $type): Collection
    {
        return static::proposes($type)->filter(fn (ModeleAffiche $modele): bool => $modele->estOuvert($organisation))->values();
    }

    /**
     * Tous les modèles proposés pour ce type d'affiche, même ceux d'un autre forfait.
     *
     * @return Collection<int, ModeleAffiche>
     */
    public static function proposes(?TypeAffiche $type): Collection
    {
        return static::query()->where('est_actif', true)->orderBy('ordre')->orderBy('id')->get()
            ->filter(fn (ModeleAffiche $modele): bool => $type === null || blank($modele->types) || in_array($type->value, $modele->types, true))->values();
    }

    public function estOuvert(Organisation $organisation): bool
    {
        return $organisation->forfait_id === null || blank($this->forfaits) || in_array($organisation->forfait_id, array_map(intval(...), $this->forfaits), true);
    }

    /**
     * Premier forfait visible qui ouvre ce modèle.
     */
    public function forfaitQuiLOuvre(): ?string
    {
        return blank($this->forfaits) ? null : Forfait::query()->whereKey($this->forfaits)->where('est_visible', true)->orderBy('ordre')->value('nom');
    }
}
