<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Signature en ligne du contrat par le propriétaire de l'organisation : qui, quand, et l'empreinte du texte signé.
 */
class SignatureContrat extends Model
{
    use AppartientAOrganisation;

    public $timestamps = false;

    protected $table = 'signatures_contrat';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $refuser = fn () => throw new LogicException('Une signature ne se modifie pas.');
        static::updating($refuser);
        static::deleting($refuser);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['signe_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Contrat, $this>
     */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }
}
