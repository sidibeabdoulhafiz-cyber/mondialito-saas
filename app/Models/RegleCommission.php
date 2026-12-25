<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Règle de commission datée (cahier des charges) : un taux pour un forfait ou une organisation, à partir d'un jour. Sans
 * règle en cours, c'est la commission du forfait. Chaque vente fige son taux dans le registre.
 */
#[Fillable(['forfait_id', 'organisation_id', 'taux', 'debut', 'fin', 'note'])]
class RegleCommission extends Model
{
    protected $table = 'regles_commission';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['taux' => 'decimal:2', 'debut' => 'date', 'fin' => 'date'];
    }

    /**
     * Taux d'une vente faite maintenant, en pour cent. La règle de l'organisation passe avant celle de son forfait.
     */
    public static function tauxPour(Organisation $organisation): float
    {
        $enCours = fn (string $colonne, ?int $id): ?self => $id === null ? null : static::query()->where($colonne, $id)
            ->whereDate('debut', '<=', today())->where(fn (Builder $query) => $query->whereNull('fin')->orWhereDate('fin', '>=', today()))
            ->orderByDesc('debut')->orderByDesc('id')->first();

        $regle = $enCours('organisation_id', $organisation->id) ?? $enCours('forfait_id', $organisation->forfait_id);

        return (float) ($regle->taux ?? $organisation->forfait?->commission ?? 0);
    }

    public static function pourcent(float $taux): string
    {
        return rtrim(rtrim(number_format($taux, 2, ',', ' '), '0'), ',').' %';
    }

    public function cible(): string
    {
        return $this->organisation ? 'Organisation « '.$this->organisation->nom.' »' : 'Forfait '.($this->forfait?->nom ?? '');
    }

    /**
     * @return BelongsTo<Forfait, $this>
     */
    public function forfait(): BelongsTo
    {
        return $this->belongsTo(Forfait::class);
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
