<?php

namespace App\Models;

use App\Enums\StatutRencontre;
use App\Events\RencontreMiseAJour;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Push\AlertesPush;
use Database\Factories\RencontreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Match d'un tournoi (repris de Mondialito Sports : Fixture). En poule, un nul ne demande rien.
 */
#[Fillable(['date_heure', 'terrain'])]
class Rencontre extends Model
{
    /** @use HasFactory<RencontreFactory> */
    use AppartientAOrganisation, HasFactory, HasUlids;

    public const PHASE_GROUPES = 'groupes';

    /** Tableau final : les tours (1 = premier tour) se suivent jusqu'à la finale. */
    public const PHASE_TABLEAU = 'tableau';

    /** Barrage pour une place libre du tableau final. */
    public const PHASE_BARRAGE = 'barrage';

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => 'planifie',
        'phase' => self::PHASE_GROUPES,
    ];

    protected static function booted(): void
    {
        static::saved(function (Rencontre $rencontre): void {
            RencontreMiseAJour::siNecessaire($rencontre);
            AlertesPush::rencontre($rencontre);
            $rencontre->journaliserUnResultatModifie();
        });
    }

    /**
     * Un match déjà terminé dont le résultat change laisse une trace dans le journal de l'organisation.
     */
    private function journaliserUnResultatModifie(): void
    {
        if ($this->wasRecentlyCreated || $this->getRawOriginal('statut') !== StatutRencontre::Termine->value
            || ! $this->wasChanged(['score_domicile', 'score_exterieur', 'tab_domicile', 'tab_exterieur', 'vainqueur_designe_id', 'forfait', 'statut'])) {
            return;
        }

        $avant = $this->getRawOriginal('score_domicile').' - '.$this->getRawOriginal('score_exterieur');
        JournalAction::noter((int) $this->organisation_id, 'resultat', 'Match '.$this->numero.' ('.$this->affiche().') : '.$avant.' devient '.($this->score() ?? 'sans score')
            .($this->wasChanged('statut') ? ', '.mb_strtolower($this->statut->getLabel()) : ''));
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
            'tour' => 'integer',
            'ordre' => 'integer',
            'tab_domicile' => 'integer',
            'tab_exterieur' => 'integer',
            'est_petite_finale' => 'boolean',
            'est_publie' => 'boolean',
            'feuille_validee_at' => 'datetime',
            'operateur_jusqu_au' => 'datetime',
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
     * @return HasMany<But, $this>
     */
    public function buts(): HasMany
    {
        return $this->hasMany(But::class);
    }

    /**
     * @return HasMany<Carton, $this>
     */
    public function cartons(): HasMany
    {
        return $this->hasMany(Carton::class);
    }

    /**
     * @return HasMany<EvenementRencontre, $this>
     */
    public function evenements(): HasMany
    {
        return $this->hasMany(EvenementRencontre::class);
    }

    /**
     * @param  Builder<Rencontre>  $query
     */
    public function scopeDePoule(Builder $query): void
    {
        $query->where('phase', self::PHASE_GROUPES);
    }

    /**
     * @param  Builder<Rencontre>  $query
     */
    public function scopeDuTableau(Builder $query): void
    {
        $query->where('phase', self::PHASE_TABLEAU);
    }

    /**
     * @param  Builder<Rencontre>  $query
     */
    public function scopeDuBarrage(Builder $query): void
    {
        $query->where('phase', self::PHASE_BARRAGE);
    }

    /**
     * Matchs visibles du public : les matchs d'un tableau en brouillon ne le sont pas.
     *
     * @param  Builder<Rencontre>  $query
     */
    public function scopePublies(Builder $query): void
    {
        $query->where('est_publie', true);
    }

    public function estDuTableau(): bool
    {
        return $this->phase === self::PHASE_TABLEAU;
    }

    public function estDuBarrage(): bool
    {
        return $this->phase === self::PHASE_BARRAGE;
    }

    public function estDePoule(): bool
    {
        return $this->phase === self::PHASE_GROUPES;
    }

    /**
     * Un match du tableau ou de barrage doit avoir un vainqueur : un nul se tranche aux tirs au but (ou par l'organisation).
     */
    public function exigeVainqueur(): bool
    {
        return $this->estDuTableau() || $this->estDuBarrage();
    }

    /**
     * « Poule A », « Barrage », « Quart de finale », « Finale », « Match pour la 3e place ».
     */
    public function libellePhase(): string
    {
        if ($this->estDuBarrage()) {
            return 'Barrage';
        }

        if (! $this->estDuTableau()) {
            return $this->poule?->nom ?? 'Match';
        }

        if ($this->est_petite_finale) {
            return 'Match pour la 3e place';
        }

        return match (true) {
            $this->numero === 'Finale' => 'Finale',
            str_starts_with($this->numero, 'DF') => 'Demi-finale',
            str_starts_with($this->numero, 'QF') => 'Quart de finale',
            str_starts_with($this->numero, 'HF') => 'Huitième de finale',
            str_starts_with($this->numero, 'SF') => 'Seizième de finale',
            default => 'Tableau final',
        };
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
        if ($this->score_domicile === null || $this->score_exterieur === null) {
            return null;
        }

        $tirs = $this->tab_domicile !== null && $this->tab_exterieur !== null
            ? ' (tab '.$this->tab_domicile.'-'.$this->tab_exterieur.')'
            : '';

        return $this->score_domicile.' – '.$this->score_exterieur.$tirs;
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function vainqueurDesigne(): BelongsTo
    {
        return $this->belongsTo(Equipe::class, 'vainqueur_designe_id');
    }

    public function perdantId(): ?int
    {
        $vainqueur = $this->vainqueurId();

        if ($vainqueur === null) {
            return null;
        }

        return $vainqueur === (int) $this->equipe_domicile_id ? (int) $this->equipe_exterieur_id : (int) $this->equipe_domicile_id;
    }

    /**
     * Vainqueur d'un match terminé ; null pour un nul ou un double forfait sans vainqueur désigné.
     */
    public function vainqueurId(): ?int
    {
        if ($this->statut !== StatutRencontre::Termine || $this->score() === null) {
            return null;
        }

        if ($this->vainqueur_designe_id) {
            return (int) $this->vainqueur_designe_id;
        }

        if ($this->forfait === 'double') {
            return $this->forfait_vainqueur_id ? (int) $this->forfait_vainqueur_id : null;
        }

        return match ($this->score_domicile <=> $this->score_exterieur) {
            1 => (int) $this->equipe_domicile_id,
            -1 => (int) $this->equipe_exterieur_id,
            default => $this->exigeVainqueur() && $this->tab_domicile !== null && $this->tab_exterieur !== null && $this->tab_domicile !== $this->tab_exterieur
                ? (int) ($this->tab_domicile > $this->tab_exterieur ? $this->equipe_domicile_id : $this->equipe_exterieur_id)
                : null,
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

    /**
     * Personne qui a la main sur la feuille (verrou à durée limitée, voir PriseDeMain).
     *
     * @return BelongsTo<User, $this>
     */
    public function operateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operateur_id');
    }

    /**
     * @return BelongsTo<Arbitre, $this>
     */
    public function arbitre(): BelongsTo
    {
        return $this->belongsTo(Arbitre::class);
    }
}
