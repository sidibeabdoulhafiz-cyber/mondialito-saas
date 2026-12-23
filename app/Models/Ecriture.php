<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * Registre financier (cahier des charges) : chaque vente y laisse une écriture qui ne change plus,
 * brut = frais du prestataire + commission + net de l'organisateur. Une correction est une écriture inverse.
 */
class Ecriture extends Model
{
    use AppartientAOrganisation;

    public const UPDATED_AT = null;

    public const TYPES = ['vente' => 'Vente', 'remboursement' => 'Remboursement'];

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $refuser = fn () => throw new LogicException('Le registre financier ne se modifie pas : passez une écriture inverse.');
        static::updating($refuser);
        static::deleting($refuser);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['brut' => 'integer', 'frais' => 'integer', 'commission' => 'integer', 'net' => 'integer', 'est_test' => 'boolean'];
    }

    /**
     * Le taux de commission est celui du forfait au moment de la vente : l'écriture le fige.
     */
    public static function vente(Paiement $paiement, int $frais): self
    {
        $commission = (int) round($paiement->montant * (float) ($paiement->organisation->forfait?->commission ?? 0) / 100);

        return self::ecrire($paiement, 'vente', $paiement->montant, $frais, $commission);
    }

    public static function remboursement(Paiement $paiement): self
    {
        $vente = $paiement->ecritures()->where('type', 'vente')->firstOrFail();

        return self::ecrire($paiement, 'remboursement', -$vente->brut, -$vente->frais, -$vente->commission);
    }

    private static function ecrire(Paiement $paiement, string $type, int $brut, int $frais, int $commission): self
    {
        $ecriture = new self;
        $ecriture->forceFill([
            'organisation_id' => $paiement->organisation_id, 'paiement_id' => $paiement->id, 'type' => $type,
            'libelle' => Str::limit($paiement->payable->libellePaiement(), 250),
            'brut' => $brut, 'frais' => $frais, 'commission' => $commission, 'net' => $brut - $frais - $commission,
            'est_test' => $paiement->est_test,
        ])->save();

        return $ecriture;
    }

    /**
     * @return BelongsTo<Paiement, $this>
     */
    public function paiement(): BelongsTo
    {
        return $this->belongsTo(Paiement::class);
    }
}
