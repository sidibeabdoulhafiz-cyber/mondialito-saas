<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Candidat d'un vote (repris de Mondialito Sports).
 */
#[Fillable(['vote_id', 'nom', 'precision', 'ordre'])]
class VoteCandidat extends Model
{
    use AppartientAOrganisation;

    /**
     * @return BelongsTo<Vote, $this>
     */
    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }
}
