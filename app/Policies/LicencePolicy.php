<?php

namespace App\Policies;

use App\Models\Licence;
use App\Models\User;
use App\Support\OrganisationCourante;

/**
 * Tout le staff voit les licences ; propriétaire et administrateurs les créent et changent leur état.
 */
class LicencePolicy
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function viewAny(User $user): bool
    {
        return $this->organisationCourante->get()?->roleDe($user)?->estStaff() ?? false;
    }

    public function view(User $user, Licence $licence): bool
    {
        return $licence->organisation->roleDe($user)?->estStaff() ?? false;
    }

    public function create(User $user): bool
    {
        return $this->organisationCourante->get()?->roleDe($user)?->peutAdministrer() ?? false;
    }

    public function update(User $user, Licence $licence): bool
    {
        return $licence->organisation->roleDe($user)?->peutAdministrer() ?? false;
    }

    public function delete(User $user, Licence $licence): bool
    {
        return false;
    }
}
