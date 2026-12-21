<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Demande reçue par le formulaire de contact de l'organisation (reprise de Mondialito Sports), suivie par son staff.
 */
#[Fillable(['nom', 'email', 'telephone', 'sujet', 'message'])]
class DemandeContact extends Model
{
    use AppartientAOrganisation;

    protected $table = 'demandes_contact';

    public const STATUTS = [
        'nouvelle' => 'Nouvelle',
        'en_cours' => 'En cours',
        'en_attente' => 'En attente du demandeur',
        'traitee' => 'Traitée',
        'archivee' => 'Archivée',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['traitee_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (DemandeContact $demande): void {
            if (! $demande->reference) {
                do {
                    $reference = 'C-'.now()->format('Y').'-'.Str::upper(Str::random(5));
                } while (static::query()->withoutGlobalScopes()->where('reference', $reference)->exists());

                $demande->reference = $reference;
            }
        });
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    /**
     * @return HasMany<HistoriqueContact, $this>
     */
    public function historique(): HasMany
    {
        return $this->hasMany(HistoriqueContact::class)->latest('id');
    }

    /**
     * Personne du staff qui suit la demande.
     *
     * @return BelongsTo<User, $this>
     */
    public function assigne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigne_a');
    }
}
