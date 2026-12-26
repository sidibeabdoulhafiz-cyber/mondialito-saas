<?php

namespace App\Models;

use App\Enums\Fonction;
use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AIdentifiantPublic;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Encart d'un partenaire ou d'un événement (repris de Mondialito Sports), affiché à des emplacements du site public.
 */
#[Fillable(['tournoi_id', 'titre', 'texte', 'image', 'lien', 'libelle_bouton', 'annonceur', 'emplacements', 'debut_at', 'fin_at', 'ordre', 'est_active'])]
class Annonce extends Model
{
    use ADesImages, AIdentifiantPublic, AppartientAOrganisation;

    private const COLONNES_IMAGES = ['image'];

    public const EMPLACEMENTS = [
        'accueil' => 'Page d’accueil',
        'actualites' => 'Actualités (liste et articles)',
        'tournoi' => 'Pages des tournois',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['emplacements' => 'array', 'debut_at' => 'date', 'fin_at' => 'date', 'est_active' => 'boolean', 'clics' => 'integer'];
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * Annonces d'une page : les générales et celles du tournoi de la page, jamais celles d'un autre tournoi. Sur une page
     * sans tournoi (accueil, actualités), une annonce de tournoi porte le nom de son tournoi.
     *
     * @return Collection<int, self>
     */
    public static function pour(Organisation $organisation, string $emplacement, ?Tournoi $tournoi = null): Collection
    {
        return $organisation->aLaFonction(Fonction::GrandsOrganisateurs)
            ? self::query()->visibles($emplacement, $tournoi)->with('tournoi')->limit(3)->get()
            : new Collection;
    }

    /**
     * Annonces visibles aujourd'hui à un emplacement ; sur la page d'un tournoi, celles du tournoi ou sans tournoi.
     */
    public function scopeVisibles(Builder $query, string $emplacement, ?Tournoi $tournoi = null): void
    {
        $query->where('est_active', true)
            ->where(fn (Builder $query) => $query->whereNull('debut_at')->orWhereDate('debut_at', '<=', today()))
            ->where(fn (Builder $query) => $query->whereNull('fin_at')->orWhereDate('fin_at', '>=', today()))
            ->whereJsonContains('emplacements', $emplacement)
            ->when($tournoi, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('tournoi_id')->orWhere('tournoi_id', $tournoi->id)))
            ->orderBy('ordre')
            ->latest('id');
    }

    public function estEnLigne(): bool
    {
        return $this->est_active
            && (! $this->debut_at || $this->debut_at->lte(today()))
            && (! $this->fin_at || $this->fin_at->gte(today()));
    }
}
