<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Voix d'un compte pour un candidat (repris de Mondialito Sports). Rien ne se remplit depuis un formulaire.
 */
class VoteParticipation extends Model
{
    use AppartientAOrganisation;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['voix' => 'integer'];
    }

    /**
     * @return BelongsTo<Vote, $this>
     */
    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }

    /**
     * @return BelongsTo<VoteCandidat, $this>
     */
    public function candidat(): BelongsTo
    {
        return $this->belongsTo(VoteCandidat::class, 'vote_candidat_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
