<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Titre ou distinction d'une édition (repris de Mondialito Sports). Visible sur le site seulement une fois validée
 * par l'organisation.
 */
#[Fillable(['tournoi_id', 'type', 'libelle', 'equipe_id', 'joueur_id', 'valeur', 'ordre'])]
class Distinction extends Model
{
    use AppartientAOrganisation;

    /** @var array<string, string> */
    public const TYPES = [
        'champion' => 'Champion', 'finaliste' => 'Finaliste', 'troisieme' => 'Troisième',
        'meilleur_buteur' => 'Meilleur buteur', 'meilleur_joueur' => 'Meilleur joueur', 'meilleur_gardien' => 'Meilleur gardien',
        'fair_play' => 'Prix du fair-play', 'autre' => 'Distinction',
    ];

    /** Distinctions d'équipe (les autres récompensent un joueur). */
    public const D_EQUIPE = ['champion', 'finaliste', 'troisieme', 'fair_play'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valide_at' => 'datetime'];
    }

    public function scopeValidees(Builder $query): void
    {
        $query->where('statut', 'validee');
    }

    public function intitule(): string
    {
        return $this->type === 'autre' || filled($this->libelle) ? ($this->libelle ?: self::TYPES['autre']) : (self::TYPES[$this->type] ?? $this->type);
    }

    public function laureat(): string
    {
        return $this->joueur ? $this->joueur->nomComplet().' · '.$this->equipe?->nom : (string) $this->equipe?->nom;
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }

    /**
     * @return BelongsTo<Joueur, $this>
     */
    public function joueur(): BelongsTo
    {
        return $this->belongsTo(Joueur::class);
    }
}
