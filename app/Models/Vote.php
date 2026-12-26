<?php

namespace App\Models;

use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Campagne de vote (repris de Mondialito Sports) : meilleur joueur, plus beau but… Gratuit : une voix par
 * compte. Payant : voix achetées en ligne.
 */
#[Fillable(['tournoi_id', 'titre', 'slug', 'description', 'image', 'prix_voix', 'max_voix_par_achat', 'debut_at', 'fin_at', 'est_publie', 'resultats_publics'])]
class Vote extends Model
{
    use ADesImages, AppartientAOrganisation;

    private const COLONNES_IMAGES = ['image'];

    /** @var array<string, mixed> */
    protected $attributes = ['prix_voix' => 0, 'max_voix_par_achat' => 50, 'est_publie' => false, 'resultats_publics' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['prix_voix' => 'integer', 'max_voix_par_achat' => 'integer', 'debut_at' => 'datetime', 'fin_at' => 'datetime', 'est_publie' => 'boolean', 'resultats_publics' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Les candidats partent avec leur vote, dans la base : leurs photos aussi.
        static::deleting(fn (self $vote) => $vote->load('candidats'));
        static::deleted(fn (self $vote) => Storage::disk('public')->delete($vote->candidats->pluck('photo')->filter()->all()));

        static::creating(function (Vote $vote): void {
            $vote->slug ??= static::nouveauSlug($vote->titre);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Adresse unique dans l'organisation.
     */
    public static function nouveauSlug(string $titre): string
    {
        $base = Str::slug($titre) ?: 'vote';
        $slug = $base;

        for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return HasMany<VoteCandidat, $this>
     */
    public function candidats(): HasMany
    {
        return $this->hasMany(VoteCandidat::class)->orderBy('ordre')->orderBy('id');
    }

    /**
     * @return HasMany<VoteParticipation, $this>
     */
    public function participations(): HasMany
    {
        return $this->hasMany(VoteParticipation::class);
    }

    public function scopePublies(Builder $query): void
    {
        $query->where('est_publie', true);
    }

    public function estGratuit(): bool
    {
        return $this->prix_voix === 0;
    }

    /**
     * « Gratuit, une voix par compte » ou « 500 F CFA la voix ».
     */
    public function regleAffichee(): string
    {
        return $this->estGratuit() ? 'Gratuit, une voix par compte' : Paiement::francs($this->prix_voix).' la voix';
    }

    /**
     * « a_venir », « clos » ou « ouvert ».
     */
    public function etat(): string
    {
        return match (true) {
            $this->debut_at && $this->debut_at->isFuture() => 'a_venir',
            $this->fin_at && $this->fin_at->isPast() => 'clos',
            default => 'ouvert',
        };
    }

    public function libelleEtat(): string
    {
        return ! $this->est_publie ? 'Non publié' : ['a_venir' => 'À venir', 'ouvert' => 'Ouvert', 'clos' => 'Clos'][$this->etat()];
    }

    public function estOuvert(): bool
    {
        return $this->est_publie && $this->etat() === 'ouvert';
    }

    /**
     * Voix comptées par candidat [id => total] : les gratuites, et les payantes dont le paiement est confirmé.
     *
     * @return array<int, int>
     */
    public function totaux(): array
    {
        return $this->participations()->where('statut', 'comptee')
            ->selectRaw('vote_candidat_id, SUM(voix) as total')->groupBy('vote_candidat_id')
            ->pluck('total', 'vote_candidat_id')->map(fn ($total): int => (int) $total)->all();
    }
}
