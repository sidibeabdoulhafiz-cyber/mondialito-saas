<?php

namespace App\Policies;

use App\Enums\RoleOrganisation;
use App\Models\Arbitre;
use App\Models\User;
use App\Support\OrganisationCourante;

/**
 * Tout le staff voit les arbitres ; propriétaire, administrateurs et gestionnaires de match les gèrent.
 */
class ArbitrePolicy
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function viewAny(User $user): bool
    {
        return $this->organisationCourante->get()?->roleDe($user)?->estStaff() ?? false;
    }

    public function view(User $user, Arbitre $arbitre): bool
    {
        return $arbitre->organisation->roleDe($user)?->estStaff() ?? false;
    }

    public function create(User $user): bool
    {
        return $this->gere($this->organisationCourante->get()?->roleDe($user));
    }

    public function update(User $user, Arbitre $arbitre): bool
    {
        return $this->gere($arbitre->organisation->roleDe($user));
    }

    /**
     * Seul un arbitre qui n'a encore aucun match se supprime ; sinon, on le désactive.
     */
    public function delete(User $user, Arbitre $arbitre): bool
    {
        return $this->update($user, $arbitre) && ! $arbitre->rencontres()->exists();
    }

    private function gere(?RoleOrganisation $role): bool
    {
        return ($role?->peutAdministrer() ?? false) || $role === RoleOrganisation::GestionnaireMatch;
    }
}
