<?php

namespace App\Models;

use App\Enums\TypeAffiche;
use App\Enums\TypeBut;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Affiches\Exemple;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Affiche dessinée par le studio. Seul son contenu est gardé : l'image se refait quand le match, la date ou le lieu change.
 */
class Affiche extends Model
{
    use AppartientAOrganisation, HasUlids;

    protected $guarded = ['*'];

    /** Équipes et matchs d'exemple, pour montrer un modèle avant de choisir. */
    public ?Exemple $exemple = null;

    protected static function booted(): void
    {
        static::deleted(fn (Affiche $affiche) => Storage::disk('local')->delete($affiche->photos ?? []));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => TypeAffiche::class, 'photos' => 'array', 'partenaires' => 'array', 'jour' => 'date'];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<Joueur, $this>
     */
    public function joueur(): BelongsTo
    {
        return $this->belongsTo(Joueur::class);
    }

    /**
     * Équipe d'un homme du match qui n'est pas dans un effectif.
     *
     * @return BelongsTo<Equipe, $this>
     */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }

    public function nomDuJoueur(): ?string
    {
        return $this->joueur?->nomComplet() ?? $this->joueur_nom;
    }

    public function equipeDuJoueur(): ?Equipe
    {
        return $this->joueur ? $this->joueur->equipe : $this->equipe;
    }

    /**
     * Buts du joueur dans ce match, sans les buts contre son camp.
     */
    public function butsDuJoueur(): int
    {
        return $this->joueur_id && $this->rencontre_id ? But::query()->where('rencontre_id', $this->rencontre_id)->where('joueur_id', $this->joueur_id)->where('type', '!=', TypeBut::ContreSonCamp)->count() : 0;
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return BelongsTo<ModeleAffiche, $this>
     */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleAffiche::class, 'modele_affiche_id');
    }

    /**
     * @return BelongsTo<Poule, $this>
     */
    public function poule(): BelongsTo
    {
        return $this->belongsTo(Poule::class);
    }

    /**
     * @return BelongsTo<Rencontre, $this>
     */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }
}
