<?php

namespace App\Models;

use App\Enums\PosteJoueur;
use App\Models\Concerns\AppartientAOrganisation;
use Database\Factories\JoueurFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
            'retrait_demande_at' => 'datetime',
        ];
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
     * Le joueur a déjà marqué ou reçu un carton : on ne le supprime plus, on le désactive.
     * Buts et cartons arrivent avec les matchs : d'ici là, aucun joueur n'a d'historique.
     */
    public function aUnHistorique(): bool
    {
        return false;
    }
}
