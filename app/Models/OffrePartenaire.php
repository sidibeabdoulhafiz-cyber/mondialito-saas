<?php

namespace App\Models;

use App\Models\Concerns\ADesImages;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Offre d'un partenaire de la plateforme aux organisateurs (maillots, coupes, impression…). À ne pas confondre avec
 * Partenaire : les sponsors d'un tournoi, qui appartiennent à son organisateur.
 */
#[Fillable(['partenaire', 'logo', 'titre', 'description', 'conditions', 'code', 'lien', 'forfaits', 'debut', 'fin', 'est_active', 'sur_le_site', 'ordre'])]
class OffrePartenaire extends Model
{
    use ADesImages;

    public const COLONNES_IMAGES = ['logo'];

    protected $table = 'offres_partenaires';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['forfaits' => 'array', 'debut' => 'date', 'fin' => 'date', 'est_active' => 'boolean', 'sur_le_site' => 'boolean', 'ordre' => 'integer'];
    }

    protected static function booted(): void
    {
        // Des nombres, pour que la recherche par forfait marche ; aucun forfait choisi veut dire « tous ».
        static::saving(fn (OffrePartenaire $offre) => $offre->forfaits = array_map(intval(...), $offre->forfaits ?? []) ?: null);
    }

    /**
     * @param  Builder<OffrePartenaire>  $query
     */
    public function scopeEnCours(Builder $query): void
    {
        $query->where('est_active', true)
            ->where(fn (Builder $query) => $query->whereNull('debut')->orWhereDate('debut', '<=', today()))
            ->where(fn (Builder $query) => $query->whereNull('fin')->orWhereDate('fin', '>=', today()))
            ->orderBy('ordre')->orderBy('id');
    }

    /**
     * Offres du forfait de l'organisation. Une organisation pilote, sans forfait, les voit toutes.
     *
     * @param  Builder<OffrePartenaire>  $query
     */
    public function scopePour(Builder $query, Organisation $organisation): void
    {
        $query->when($organisation->forfait_id, fn (Builder $query, int $forfait) => $query
            ->where(fn (Builder $query) => $query->whereNull('forfaits')->orWhereJsonContains('forfaits', $forfait)));
    }

    /**
     * @return BelongsToMany<Organisation, $this>
     */
    public function organisations(): BelongsToMany
    {
        return $this->belongsToMany(Organisation::class, 'offre_partenaire_organisation')->withPivot('user_id')->withTimestamps();
    }
}
