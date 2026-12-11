<?php

namespace App\Models;

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
/**
 * L'adresse e-mail doit être confirmée avant d'entrer dans l'espace organisateur :
 * elle devient le contact des organisations créées par ce compte.
 */
class User extends Authenticatable implements FilamentUser, HasTenants, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'est_super_admin' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Organisation, $this, Membre>
     */
    public function organisations(): BelongsToMany
    {
        return $this->belongsToMany(Organisation::class, 'membres')
            ->using(Membre::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Organisations dont ce compte fait partie du staff et dont la gestion est ouverte.
     *
     * @return BelongsToMany<Organisation, $this, Membre>
     */
    public function organisationsGerees(): BelongsToMany
    {
        return $this->organisations()
            ->wherePivotIn('role', array_map(fn (RoleOrganisation $role): string => $role->value, RoleOrganisation::rolesStaff()))
            ->where('organisations.statut', '!=', StatutOrganisation::Suspendue->value);
    }

    public function estSuperAdmin(): bool
    {
        return $this->est_super_admin === true;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'plateforme' => $this->estSuperAdmin(),
            // Tout compte peut ouvrir l'espace organisateur pour créer sa propre organisation ;
            // l'accès à chaque organisation est contrôlé par canAccessTenant().
            'organisateur' => true,
            default => false,
        };
    }

    /**
     * @return Collection<int, Organisation>
     */
    public function getTenants(Panel $panel): Collection
    {
        return $this->organisationsGerees()->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Organisation
            && $this->organisationsGerees()->whereKey($tenant->getKey())->exists();
    }
}
