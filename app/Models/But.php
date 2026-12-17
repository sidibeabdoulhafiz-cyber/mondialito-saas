<?php

namespace App\Models;

use App\Enums\TypeBut;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Push\AlertesPush;
use Database\Factories\ButFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * But inscrit sur la feuille de match. Annulé (avec motif), il reste en base mais ne compte plus nulle part.
 */
class But extends Model
{
    /** @use HasFactory<ButFactory> */
    use AppartientAOrganisation, HasFactory;

    protected static function booted(): void
    {
        static::addGlobalScope('valide', fn (Builder $query) => $query->whereNull($query->getModel()->getTable().'.annule_at'));
        static::created(fn (But $but) => AlertesPush::but($but));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TypeBut::class,
            'minute' => 'integer',
            'annule_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Rencontre, $this>
     */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }

    /**
     * @return BelongsTo<Joueur, $this>
     */
    public function joueur(): BelongsTo
    {
        return $this->belongsTo(Joueur::class);
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }
}
