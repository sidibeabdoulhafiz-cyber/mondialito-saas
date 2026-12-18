<?php

namespace App\Models;

use App\Enums\PosteJoueur;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Carrieres\Carrieres;
use Database\Factories\JoueurFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Joueur de l'effectif d'une équipe, saisi par son président ou par l'organisation.
 * Il n'est retiré qu'avec l'accord de l'organisation.
 */
#[Fillable(['prenom', 'nom', 'poste', 'numero', 'date_naissance', 'photo'])]
class Joueur extends Model
{
    /** @use HasFactory<JoueurFactory> */
    use AppartientAOrganisation, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'poste' => PosteJoueur::class,
            'numero' => 'integer',
            'date_naissance' => 'date',
            'est_actif' => 'boolean',
            'inconnu' => 'boolean',
            'retrait_demande_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Carrière commune à toute la plateforme (reprise de Mondialito Sports).
        static::saved(function (Joueur $joueur): void {
            // Le « joueur inconnu » d'une édition passée n'a pas de carrière.
            if (! $joueur->inconnu && (! $joueur->sportif_id || $joueur->wasChanged(['nom', 'prenom', 'date_naissance']))) {
                Carrieres::rattacher($joueur);
            }
        });
    }

    /**
     * @return BelongsTo<Sportif, $this>
     */
    public function sportif(): BelongsTo
    {
        return $this->belongsTo(Sportif::class);
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }

    public function scopeActifs(Builder $query): void
    {
        $query->where('est_actif', true);
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    /**
     * @return HasMany<But, $this>
     */
    public function buts(): HasMany
    {
        return $this->hasMany(But::class);
    }

    /**
     * @return HasMany<Carton, $this>
     */
    public function cartons(): HasMany
    {
        return $this->hasMany(Carton::class);
    }

    /**
     * Le joueur figure sur une feuille de match (même une saisie annulée) : on ne le supprime plus, on le désactive.
     */
    public function aUnHistorique(): bool
    {
        return $this->buts()->withoutGlobalScope('valide')->exists()
            || $this->cartons()->withoutGlobalScope('valide')->exists();
    }
}
