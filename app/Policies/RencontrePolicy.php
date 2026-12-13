<?php

namespace App\Policies;

use App\Models\Rencontre;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Tournois\Resultats;

/**
 * Tout le staff voit les matchs ; propriétaire, administrateurs et gestionnaires de match les font vivre.
 */
class RencontrePolicy
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function viewAny(User $user): bool
    {
        return $this->organisationCourante->get()?->roleDe($user)?->estStaff() ?? false;
    }

    public function view(User $user, Rencontre $rencontre): bool
    {
        return $rencontre->tournoi->organisation->roleDe($user)?->estStaff() ?? false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Rencontre $rencontre): bool
    {
        return Resultats::peutGerer($user, $rencontre);
    }

    public function delete(User $user, Rencontre $rencontre): bool
    {
        return false;
    }
}
