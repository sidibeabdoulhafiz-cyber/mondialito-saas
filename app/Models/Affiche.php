<?php

namespace App\Models;

use App\Enums\TypeAffiche;
use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Affiche dessinée par le studio. Seul son contenu est gardé : l'image se refait quand le match, la date ou le lieu change.
 */
class Affiche extends Model
{
    use AppartientAOrganisation, HasUlids;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::deleted(fn (Affiche $affiche) => Storage::disk('local')->delete($affiche->photos ?? []));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => TypeAffiche::class, 'photos' => 'array', 'partenaires' => 'array', 'jour' => 'date'];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<Tournoi, $this>
     */
    public function tournoi(): BelongsTo
    {
        return $this->belongsTo(Tournoi::class);
    }

    /**
     * @return BelongsTo<ModeleAffiche, $this>
     */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleAffiche::class, 'modele_affiche_id');
    }

    /**
     * @return BelongsTo<Poule, $this>
     */
    public function poule(): BelongsTo
    {
        return $this->belongsTo(Poule::class);
    }

    /**
     * @return BelongsTo<Rencontre, $this>
     */
    public function rencontre(): BelongsTo
    {
        return $this->belongsTo(Rencontre::class);
    }
}
