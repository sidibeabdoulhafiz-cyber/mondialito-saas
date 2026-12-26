<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Question d'un organisateur à la plateforme, et sa réponse.
 */
#[Fillable(['sujet', 'message', 'urgente'])]
class DemandeSupport extends Model
{
    use AppartientAOrganisation;

    protected $table = 'demandes_support';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['urgente' => 'boolean', 'repondue_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
