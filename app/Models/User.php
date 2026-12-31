<?php

namespace App\Models;

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Models\Concerns\AIdentifiantPublic;
use App\Support\Organisations\Assistance;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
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
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasTenants, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use AIdentifiantPublic, HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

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
            'supprime_at' => 'datetime',
            'bloque_at' => 'datetime',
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

    public function estBloque(): bool
    {
        return $this->bloque_at !== null;
    }

    /**
     * Super administrateurs qui peuvent encore se connecter.
     *
     * @param  Builder<User>  $query
     */
    public function scopeSuperAdminsActifs(Builder $query): void
    {
        $query->where('est_super_admin', true)->whereNull('supprime_at')->whereNull('bloque_at');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Compte anonymisé ou bloqué par la plateforme : plus aucune connexion.
        if ($this->supprime_at !== null || $this->estBloque()) {
            return false;
        }

        return match ($panel->getId()) {
            'plateforme' => $this->estSuperAdmin(),
            // Tout compte peut ouvrir l'espace organisateur pour créer sa propre organisation ;
            // l'accès à chaque organisation est contrôlé par canAccessTenant().
            'organisateur' => true,
            // Espace des présidents d'équipe : tout compte peut y demander la présidence.
            'equipe' => true,
            default => false,
        };
    }

    /**
     * @return Collection<int, Organisation>
     */
    public function getTenants(Panel $panel): Collection
    {
        return $panel->getId() === 'equipe'
            ? $this->organisationsPresidees()->get()
            : $this->organisationsGerees()->get()->push(Assistance::organisation($this))->filter()->unique('id')->values();
    }

    /**
     * Dans l'espace des présidents, toute organisation active s'ouvre : on y demande la présidence,
     * puis on y inscrit ses équipes. Dans l'espace organisateur, seul le staff entre.
     */
    public function canAccessTenant(Model $tenant): bool
    {
        if (! $tenant instanceof Organisation) {
            return false;
        }

        if (Filament::getCurrentPanel()?->getId() === 'equipe') {
            return $tenant->statut === StatutOrganisation::Active;
        }

        return Assistance::estEnCours($tenant, $this) || $this->organisationsGerees()->whereKey($tenant->getKey())->exists();
    }

    /**
     * Organisations actives où ce compte est président d'équipe.
     *
     * @return BelongsToMany<Organisation, $this, Membre>
     */
    public function organisationsPresidees(): BelongsToMany
    {
        return $this->organisations()
            ->wherePivot('role', RoleOrganisation::PresidentEquipe->value)
            ->where('organisations.statut', StatutOrganisation::Active->value);
    }
}
