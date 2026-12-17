<?php

namespace App\Models;

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Support\Marque;
use Database\Factories\OrganisationFactory;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Espace isolé d'un organisateur de tournois.
 *
 * Elle n'est pas elle-même filtrée par organisation : c'est elle qui sert de filtre aux données métier.
 */
#[Fillable(['nom', 'slug', 'statut', 'email', 'telephone', 'logo', 'couleur'])]
class Organisation extends Model implements HasName
{
    /** @use HasFactory<OrganisationFactory> */
    use HasFactory, HasUlids;

    /**
     * Sous-domaines réservés à la plateforme.
     *
     * @var list<string>
     */
    public const SLUGS_RESERVES = [
        'www', 'app', 'api', 'admin', 'plateforme', 'organisateur', 'mail', 'smtp',
        'demo', 'staging', 'preprod', 'test', 'support', 'aide', 'static', 'cdn',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * Pose le logo de l'organisation et en tire sa couleur : son espace prend alors les couleurs de son logo.
     * Le chemin est celui du fichier sur le disque public.
     */
    public function definirLogo(?string $chemin): void
    {
        $this->logo = $chemin;
        $this->couleur = $chemin ? Marque::couleurDominante(Storage::disk('public')->path($chemin)) : null;
        $this->save();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut' => StatutOrganisation::class,
            'valide_at' => 'datetime',
            'suspendu_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<User, $this, Membre>
     */
    public function membres(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'membres')
            ->using(Membre::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Tournoi, $this>
     */
    public function tournois(): HasMany
    {
        return $this->hasMany(Tournoi::class);
    }

    public function ajouterMembre(User $user, RoleOrganisation $role): void
    {
        $this->membres()->syncWithoutDetaching([$user->getKey() => ['role' => $role->value]]);
    }

    public function roleDe(User $user): ?RoleOrganisation
    {
        /** @var Membre|null $membre */
        $membre = Membre::query()
            ->where('organisation_id', $this->getKey())
            ->where('user_id', $user->getKey())
            ->first();

        return $membre?->role;
    }

    public function getFilamentName(): string
    {
        return $this->nom;
    }
}
