<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part d'un affilié sur une vente payée. L'organisateur la lui verse lui-même, puis le note.
 */
class GainAffilie extends Model
{
    use AppartientAOrganisation;

    public const STATUTS = ['a_verser' => 'À verser', 'verse' => 'Versé', 'annule' => 'Annulé'];

    protected $table = 'gains_affilies';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['vente' => 'integer', 'montant' => 'integer', 'est_test' => 'boolean', 'verse_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Affilie, $this>
     */
    public function affilie(): BelongsTo
    {
        return $this->belongsTo(Affilie::class);
    }

    /**
     * @return BelongsTo<Paiement, $this>
     */
    public function paiement(): BelongsTo
    {
        return $this->belongsTo(Paiement::class);
    }
}
