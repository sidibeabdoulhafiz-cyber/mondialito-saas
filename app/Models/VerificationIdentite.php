<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce d'identité du propriétaire, demandée avant son premier retrait.
 */
#[Hidden(['recto', 'verso'])]
class VerificationIdentite extends Model
{
    use AppartientAOrganisation;

    public const PIECES = ['cni' => 'Carte d’identité', 'passeport' => 'Passeport', 'permis' => 'Permis de conduire', 'attestation' => 'Attestation d’identité'];

    public const STATUTS = ['en_attente' => 'À vérifier', 'acceptee' => 'Vérifiée', 'refusee' => 'Refusée'];

    protected $table = 'verifications_identite';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['decide_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
