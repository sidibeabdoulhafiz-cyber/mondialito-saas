<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Réclamation d'un président d'équipe sur un match terminé (cahier des charges, discipline).
 */
#[Fillable(['rencontre_id', 'equipe_id', 'user_id', 'motif'])]
class Reclamation extends Model
{
    use AppartientAOrganisation;

    public const STATUTS = ['en_attente' => 'En attente', 'acceptee' => 'Acceptée', 'rejetee' => 'Rejetée'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'en_attente'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['traitee_at' => 'datetime'];
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    /**
     * @return BelongsTo<Rencontre, $this>
     */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }

    /**
     * @return BelongsTo<Equipe, $this>
     */
    public function equipe(): BelongsTo
    {
        return $this->belongsTo(Equipe::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
