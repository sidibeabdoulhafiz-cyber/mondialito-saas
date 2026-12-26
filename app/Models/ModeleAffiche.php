<?php

namespace App\Models;

use App\Enums\TypeAffiche;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle du catalogue d'affiches, tenu par la plateforme : son décor, les affiches et les forfaits où il sert.
 */
#[Fillable(['nom', 'decor', 'image', 'teinte', 'est_clair', 'types', 'forfaits', 'est_actif', 'ordre'])]
class ModeleAffiche extends Model
{
    public const DECORS = ['geometrie' => 'Géométrique', 'rayures' => 'Rayures', 'arcs' => 'Arcs', 'vagues' => 'Vagues', 'image' => 'Image du graphiste'];

    protected $table = 'modeles_affiche';

    /** @var array<string, mixed> */
    protected $attributes = ['decor' => 'geometrie', 'teinte' => 60, 'est_clair' => false, 'est_actif' => true, 'ordre' => 0];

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
        return static::query()->where('est_actif', true)->orderBy('ordre')->orderBy('id')->get()
            ->filter(fn (ModeleAffiche $modele): bool => ($type === null || blank($modele->types) || in_array($type->value, $modele->types, true))
                && ($organisation->forfait_id === null || blank($modele->forfaits) || in_array($organisation->forfait_id, array_map(intval(...), $modele->forfaits), true)))->values();
    }
}
