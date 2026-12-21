<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Étape du suivi d'une demande de contact : création, réponse, note interne, changement de statut, échec d'envoi.
 */
#[Fillable(['demande_contact_id', 'user_id', 'type', 'contenu', 'piece_jointe', 'piece_jointe_nom'])]
class HistoriqueContact extends Model
{
    use AppartientAOrganisation;

    protected $table = 'historique_contact';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
