<?php

namespace App\Models;

use App\Enums\StatutTournoi;
use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Paiements\Paiements;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Offre de billets (reprise de Mondialito Sports) : entrée d'un match ou de tout un tournoi.
 */
#[Fillable(['tournoi_id', 'rencontre_id', 'libelle', 'description', 'image', 'prix', 'quota', 'max_par_commande', 'vente_fin_at', 'est_active', 'visible_autres_tournois'])]
class OffreBillet extends Model
{
    use ADesImages, AppartientAOrganisation, HasUlids;

    private const COLONNES_IMAGES = ['image'];

    protected $table = 'offres_billets';

    /** @var array<string, mixed> */
    protected $attributes = ['prix' => 0, 'est_active' => true, 'max_par_commande' => 10, 'visible_autres_tournois' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['vente_fin_at' => 'datetime', 'est_active' => 'boolean', 'visible_autres_tournois' => 'boolean', 'prix' => 'integer', 'quota' => 'integer', 'max_par_commande' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return BelongsTo<Rencontre, $this>
     */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }

    /**
     * @return HasMany<CommandeBillet, $this>
     */
    public function commandes(): HasMany
    {
        return $this->hasMany(CommandeBillet::class);
    }

    /**
     * @return HasMany<Billet, $this>
     */
    public function billets(): HasMany
    {
        return $this->hasMany(Billet::class);
    }

    /**
     * Offres montrées au public : vente ouverte, tournoi public.
     */
    public function scopeEnVente(Builder $query): void
    {
        $query->where('est_active', true)
            ->where(fn (Builder $query) => $query->whereNull('vente_fin_at')->orWhere('vente_fin_at', '>', now()))
            ->whereHas('tournoi', fn (Builder $query) => $query->publics()->whereNotIn('statut', [StatutTournoi::Termine, StatutTournoi::Annule]));
    }

    /**
     * Places prises : billets payés et commandes en cours de paiement, réservées 24 h.
     */
    public function placesPrises(): int
    {
        return (int) $this->commandes()->reservantes()->sum('quantite');
    }

    /**
     * Null : sans limite.
     */
    public function placesRestantes(): ?int
    {
        return $this->quota === null ? null : max(0, $this->quota - $this->placesPrises());
    }

    /**
     * Raison pour laquelle on ne peut pas prendre de billet maintenant (null = en vente).
     */
    public function motifFermee(): ?string
    {
        return match (true) {
            ! static::query()->enVente()->whereKey($this->id)->exists() => 'La vente de ces billets est terminée.',
            $this->prix > 0 && ! Paiements::estOuvert() => 'Le paiement en ligne n’est pas encore ouvert.',
            $this->placesRestantes() === 0 => 'Complet : il ne reste plus de place.',
            default => null,
        };
    }

    public function prixAffiche(): string
    {
        return $this->prix === 0 ? 'Gratuit' : Paiement::francs($this->prix);
    }

    /**
     * « Lions – Éléphants, samedi 3 janvier à 16h00 », ou null pour tout le tournoi ou un match pas encore publié.
     */
    public function match(): ?string
    {
        if (! $this->rencontre?->est_publie) {
            return null;
        }

        return $this->rencontre->affiche().($this->rencontre->date_heure ? ', '.$this->rencontre->date_heure->translatedFormat('l j F à H\hi') : '');
    }
}
