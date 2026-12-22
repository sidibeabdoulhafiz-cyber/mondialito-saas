<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Circuit multi-tournois (cahier des charges) : des tournois de l'organisation et un barème de points.
 */
#[Fillable(['nom', 'description', 'bareme', 'est_publie'])]
class Circuit extends Model
{
    use AppartientAOrganisation;

    /**
     * Places récompensées, de la meilleure à la moins bonne ; une équipe ne reçoit que les points de sa meilleure place.
     */
    public const PLACES = [
        'champion' => 'Champion', 'finaliste' => 'Finaliste', 'troisieme' => 'Troisième', 'demi' => 'Demi-finaliste',
        'quart' => 'Quart de finaliste', 'participation' => 'Participation',
    ];

    /** @var array<string, int> */
    public const BAREME_PAR_DEFAUT = ['champion' => 10, 'finaliste' => 7, 'troisieme' => 5, 'demi' => 4, 'quart' => 2, 'participation' => 1];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['bareme' => 'array', 'est_publie' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (Circuit $circuit): void {
            $base = Str::slug($circuit->nom) ?: 'circuit';
            $slug = $base;

            for ($suffixe = 2; static::query()->where('slug', $slug)->exists(); $suffixe++) {
                $slug = $base.'-'.$suffixe;
            }

            $circuit->slug = $slug;
        });
    }

    /**
     * @param  Builder<Circuit>  $query
     */
    public function scopePublies(Builder $query): void
    {
        $query->where('est_publie', true);
    }

    /**
     * @return BelongsToMany<Tournoi, $this>
     */
    public function tournois(): BelongsToMany
    {
        return $this->belongsToMany(Tournoi::class)->orderBy('date_debut');
    }
}
