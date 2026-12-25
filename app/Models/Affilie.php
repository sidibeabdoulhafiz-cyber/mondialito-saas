<?php

namespace App\Models;

use App\Models\Concerns\AppartientAOrganisation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Personne qui fait vendre des billets avec son lien, contre une part de chaque vente.
 */
#[Fillable(['nom', 'email', 'telephone', 'taux', 'est_actif'])]
#[Hidden(['cle'])]
class Affilie extends Model
{
    use AppartientAOrganisation;

    /** @var array<string, mixed> */
    protected $attributes = ['est_actif' => true];

    protected static function booted(): void
    {
        static::creating(function (self $affilie): void {
            $affilie->code ??= Str::lower(Str::random(8));
            $affilie->cle ??= Str::random(40);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['taux' => 'decimal:2', 'est_actif' => 'boolean'];
    }

    /**
     * Lien à partager : il ouvre les billets et garde l'affilié 30 jours sur l'appareil du visiteur.
     */
    public function lienDePartage(?OffreBillet $offre = null): string
    {
        return route('organisation.affilie', ['organisation' => $this->organisation->slug, 'code' => $this->code, 'offre' => $offre?->ulid]);
    }

    public function lienDeSuivi(): string
    {
        return route('organisation.affiliation', ['organisation' => $this->organisation->slug, 'cle' => $this->cle]);
    }

    /**
     * @return HasMany<CommandeBillet, $this>
     */
    public function commandes(): HasMany
    {
        return $this->hasMany(CommandeBillet::class);
    }

    /**
     * @return HasMany<GainAffilie, $this>
     */
    public function gains(): HasMany
    {
        return $this->hasMany(GainAffilie::class);
    }
}
