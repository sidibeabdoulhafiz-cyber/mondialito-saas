<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Database\Factories\PouleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Poule d'un tournoi « poules puis phase finale » : « Poule A », « Poule B »…
 */
#[Fillable(['nom', 'ordre'])]
class Poule extends Model
{
    /** @use HasFactory<PouleFactory> */
    use AppartientAOrganisation, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return HasMany<Equipe, $this>
     */
    public function equipes(): HasMany
    {
        return $this->hasMany(Equipe::class)->orderBy('nom');
    }

    /**
     * @return HasMany<Rencontre, $this>
     */
    public function rencontres(): HasMany
    {
        return $this->hasMany(Rencontre::class)->orderBy('journee')->orderBy('numero');
    }

    /**
     * Lettre de la poule (« A » pour « Poule A »).
     */
    public function lettre(): string
    {
        return trim(str_replace('Poule', '', $this->nom));
    }
}
