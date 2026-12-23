<?php

namespace App\Models;

use App\Enums\StatutPaiement;
use App\Models\Concerns\AppartientAOrganisation;
use App\Support\Paiements\Payable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Paiement en ligne d'un achat (repris de Mondialito Sports). Rien ne vient d'un formulaire : le statut ne change que
 * par App\Support\Paiements\Paiements.
 *
 * @property-read Model&Payable $payable
 */
class Paiement extends Model
{
    use AppartientAOrganisation;

    public const OBJETS = ['billets' => 'Billetterie', 'votes' => 'Votes', 'licences' => 'Licences'];

    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'en_attente', 'est_test' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['statut' => StatutPaiement::class, 'montant' => 'integer', 'est_test' => 'boolean', 'paye_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * Référence lisible au téléphone : P-7K3P9QXA.
     */
    public static function nouvelleReference(): string
    {
        do {
            $reference = 'P-'.strtr(strtoupper(Str::random(8)), ['0' => '7', 'O' => 'P', 'I' => 'K', '1' => '9', 'L' => 'M']);
        } while (static::query()->withoutGlobalScopes()->where('reference', $reference)->exists());

        return $reference;
    }

    public static function francs(int $montant): string
    {
        return number_format($montant, 0, ',', ' ').' F CFA';
    }

    public function montantAffiche(): string
    {
        return self::francs($this->montant);
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Ecriture, $this>
     */
    public function ecritures(): HasMany
    {
        return $this->hasMany(Ecriture::class);
    }
}
