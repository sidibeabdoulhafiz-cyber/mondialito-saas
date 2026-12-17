<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Club (repris de Mondialito Sports) : chaque inscription d'équipe (une par tournoi) lui est rattachée, dans toutes
 * les organisations.
 */
#[Fillable(['nom', 'slug', 'cle', 'president_id'])]
class Club extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Inscriptions de toutes les organisations : à lire hors du filtre d'organisation.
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
    public function president(): BelongsTo
    {
        return $this->belongsTo(User::class, 'president_id');
    }
}
