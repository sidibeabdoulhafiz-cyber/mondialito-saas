<?php

namespace App\Models;

use App\Models\Concerns\ADesImages;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Partenaire (sponsor) d'une organisation : son nom et son logo se placent sur les affiches.
 */
#[Fillable(['tournoi_id', 'nom', 'logo', 'ordre'])]
class Partenaire extends Model
{
    use ADesImages, AppartientAOrganisation;

    private const COLONNES_IMAGES = ['logo'];

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * Partenaires d'un tournoi : les siens et ceux de toute l'organisation, jamais ceux d'un autre tournoi.
     *
     * @param  Builder<Partenaire>  $query
     */
    public function scopePourTournoi(Builder $query, ?int $tournoiId): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('tournoi_id')->when($tournoiId, fn (Builder $query) => $query->orWhere('tournoi_id', $tournoiId)))
            ->orderByRaw('tournoi_id is null')->orderBy('ordre')->orderBy('id');
    }
}
