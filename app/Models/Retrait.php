<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Retrait du portefeuille d'une organisation vers un compte Mobile Money.
 */
class Retrait extends Model
{
    use AppartientAOrganisation;

    public const OPERATEURS = ['wave' => 'Wave', 'orange' => 'Orange Money', 'mtn' => 'MTN MoMo', 'moov' => 'Moov Money'];

    public const STATUTS = ['demande' => 'Demandé', 'verse' => 'Versé', 'refuse' => 'Refusé'];

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['montant' => 'integer', 'est_test' => 'boolean', 'traite_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
