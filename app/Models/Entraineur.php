<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Entraîneur d'une ou plusieurs équipes, suivi d'un tournoi à l'autre (repris de Mondialito Sports), dans toutes
 * les organisations. Seul son nom est public.
 */
#[Fillable(['nom', 'slug', 'cle', 'ajoute_par'])]
class Entraineur extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Équipes de toutes les organisations : à lire hors du filtre d'organisation.
     *
     * @return HasMany<Equipe, $this>
     */
    public function equipes(): HasMany
    {
        return $this->hasMany(Equipe::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ajoute_par');
    }
}
