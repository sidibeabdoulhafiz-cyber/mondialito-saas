<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Carrière d'un sportif (reprise de Mondialito Sports), commune à toutes les organisations : chaque fiche joueur
 * d'un tournoi y est rattachée.
 */
#[Fillable(['slug', 'prenom', 'nom', 'cle', 'date_naissance'])]
class Sportif extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date_naissance' => 'date'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Fiches de toutes les organisations : à lire hors du filtre d'organisation.
     *
     * @return HasMany<Joueur, $this>
     */
    public function joueurs(): HasMany
    {
        return $this->hasMany(Joueur::class);
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }
}
