<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Database\Factories\ArbitreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Arbitre de l'organisation, désigné sur les matchs (repris de Mondialito Sports).
 * Un arbitre qui a déjà arbitré n'est pas supprimé : il est désactivé.
 */
#[Fillable(['prenom', 'nom', 'telephone', 'est_actif'])]
class Arbitre extends Model
{
    /** @use HasFactory<ArbitreFactory> */
    use AppartientAOrganisation, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['est_actif' => 'boolean'];
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    /**
     * @param  Builder<Arbitre>  $query
     */
    public function scopeActifs(Builder $query): void
    {
        $query->where('est_actif', true);
    }

    /**
     * @return HasMany<Rencontre, $this>
     */
    public function rencontres(): HasMany
    {
        return $this->hasMany(Rencontre::class);
    }
}
