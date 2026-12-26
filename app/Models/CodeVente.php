<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Code de réduction d'un organisateur, sur ses billets.
 */
#[Fillable(['offre_billet_id', 'code', 'type', 'valeur', 'max_utilisations', 'debut', 'fin', 'est_actif'])]
class CodeVente extends Model
{
    use AppartientAOrganisation;

    public const TYPES = ['pourcent' => 'Réduction en %', 'montant' => 'Réduction en F CFA'];

    protected $table = 'codes_vente';

    /** @var array<string, mixed> */
    protected $attributes = ['type' => 'pourcent', 'est_actif' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valeur' => 'integer', 'max_utilisations' => 'integer', 'debut' => 'date', 'fin' => 'date', 'est_actif' => 'boolean'];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::set(fn (string $valeur): string => self::normaliser($valeur));
    }

    public static function normaliser(string $code): string
    {
        return Str::upper((string) preg_replace('/\s+/', '', $code));
    }

    /**
     * Commandes payées ou en cours de paiement.
     */
    public function utilisations(): int
    {
        return $this->commandes()->reservantes()->count();
    }

    /**
     * Raison du refus, ou null.
     */
    public function motifRefus(OffreBillet $offre): ?string
    {
        return match (true) {
            ! $this->est_actif, $this->debut?->isFuture() => 'Ce code n’est pas valable en ce moment.',
            $this->fin?->copy()->endOfDay()->isPast() => 'Ce code a expiré.',
            $this->offre_billet_id !== null && (int) $this->offre_billet_id !== (int) $offre->id => 'Ce code ne concerne pas ces billets.',
            $this->max_utilisations !== null && $this->utilisations() >= $this->max_utilisations => 'Ce code a déjà été utilisé le nombre de fois prévu.',
            default => null,
        };
    }

    /**
     * Réduction sur ce total. Ce qui reste à payer est nul, ou au moins le minimum du paiement en ligne.
     */
    public function reduction(int $total): int
    {
        $reduction = min($total, $this->type === 'pourcent' ? (int) round($total * min(100, $this->valeur) / 100) : $this->valeur);
        $reste = $total - $reduction;

        return $reste > 0 && $reste < config('paiements.minimum') ? max(0, $total - config('paiements.minimum')) : $reduction;
    }

    public function valeurAffichee(): string
    {
        return $this->type === 'pourcent' ? '-'.$this->valeur.' %' : '-'.Paiement::francs($this->valeur);
    }

    /**
     * @return BelongsTo<OffreBillet, $this>
     */
    public function offre(): BelongsTo
    {
        return $this->belongsTo(OffreBillet::class, 'offre_billet_id');
    }

    /**
     * @return HasMany<CommandeBillet, $this>
     */
    public function commandes(): HasMany
    {
        return $this->hasMany(CommandeBillet::class);
    }
}
