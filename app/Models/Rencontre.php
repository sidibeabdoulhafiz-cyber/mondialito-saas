<?php

namespace App\Models;

use App\Enums\StatutRencontre;
use App\Models\Concerns\AppartientAOrganisation;
use Database\Factories\RencontreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Match d'un tournoi (repris de Mondialito Sports : Fixture). En poule, un nul ne demande rien.
 */
#[Fillable(['date_heure', 'terrain'])]
class Rencontre extends Model
{
    /** @use HasFactory<RencontreFactory> */
    use AppartientAOrganisation, HasFactory, HasUlids;

    public const PHASE_GROUPES = 'groupes';

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'planifie',
        'phase' => self::PHASE_GROUPES,
    ];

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutRencontre::class,
            'date_heure' => 'datetime',
            'score_domicile' => 'integer',
            'score_exterieur' => 'integer',
            'journee' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return BelongsTo<Poule, $this>
     */
    public function poule(): BelongsTo
    {
        return $this->belongsTo(Poule::class);
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function equipeDomicile(): BelongsTo
    {
        return $this->belongsTo(Equipe::class, 'equipe_domicile_id');
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function equipeExterieur(): BelongsTo
    {
        return $this->belongsTo(Equipe::class, 'equipe_exterieur_id');
    }

    /**
     * @param  Builder<Rencontre>  $query
     */
    public function scopeDePoule(Builder $query): void
    {
        $query->where('phase', self::PHASE_GROUPES);
    }

    /**
     * Matchs qui comptent au classement : en cours ou terminés, avec un score.
     *
     * @param  Builder<Rencontre>  $query
     */
    public function scopeComptes(Builder $query): void
    {
        $query->whereIn('statut', [StatutRencontre::EnCours->value, StatutRencontre::Termine->value])
            ->whereNotNull('score_domicile')
            ->whereNotNull('score_exterieur');
    }

    public function affiche(): string
    {
        return $this->equipeDomicile->nom.' – '.$this->equipeExterieur->nom;
    }

    public function score(): ?string
    {
        return $this->score_domicile === null || $this->score_exterieur === null
            ? null
            : $this->score_domicile.' – '.$this->score_exterieur;
    }

    /**
     * Vainqueur d'un match terminé ; null pour un nul ou un double forfait sans vainqueur désigné.
     */
    public function vainqueurId(): ?int
    {
        if ($this->statut !== StatutRencontre::Termine || $this->score() === null) {
            return null;
        }

        if ($this->forfait === 'double') {
            return $this->forfait_vainqueur_id ? (int) $this->forfait_vainqueur_id : null;
        }

        return match ($this->score_domicile <=> $this->score_exterieur) {
            1 => (int) $this->equipe_domicile_id,
            -1 => (int) $this->equipe_exterieur_id,
            default => null,
        };
    }

    /**
     * « Forfait de X », « Double forfait », ou null.
     */
    public function texteForfait(): ?string
    {
        return match ($this->forfait) {
            'domicile' => 'Forfait de '.$this->equipeDomicile->nom,
            'exterieur' => 'Forfait de '.$this->equipeExterieur->nom,
            'double' => 'Double forfait',
            default => null,
        };
    }
}
