<?php

namespace App\Models;

use App\Enums\TypeConception;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Visuel demandé à la plateforme : le fichier numérique est compris selon le forfait, l'impression se paie à part.
 */
class Conception extends Model
{
    use AppartientAOrganisation;

    public const STATUTS = ['demandee' => 'Demandée', 'livree' => 'Livrée', 'refusee' => 'Refusée'];

    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['statut' => 'demandee'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => TypeConception::class, 'livree_at' => 'datetime', 'impression_acceptee_at' => 'datetime', 'impression_prix' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }
}
