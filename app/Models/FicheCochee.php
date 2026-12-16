<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une impression de la fiche de match à cocher : position des cases, puis résultat de la vérification par photo
 * (reprise de Mondialito Sports).
 */
class FicheCochee extends Model
{
    use AppartientAOrganisation;

    protected $table = 'fiches_cochees';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['layout' => 'array', 'resultat' => 'array', 'verifiee_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Rencontre, $this>
     */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verificateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifiee_par');
    }
}
