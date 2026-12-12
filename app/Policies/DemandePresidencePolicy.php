<?php

namespace App\Policies;

use App\Models\DemandePresidence;
use App\Models\User;
use App\Support\OrganisationCourante;

/**
 * Propriétaire et administrateurs examinent les demandes de présidence ; elles se déposent depuis l'espace équipe.
 */
class DemandePresidencePolicy
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function viewAny(User $user): bool
    {
        return $this->organisationCourante->get()?->roleDe($user)?->peutAdministrer() ?? false;
    }

    public function view(User $user, DemandePresidence $demande): bool
    {
        return $this->update($user, $demande);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, DemandePresidence $demande): bool
    {
        return $demande->organisation->roleDe($user)?->peutAdministrer() ?? false;
    }

    public function delete(User $user, DemandePresidence $demande): bool
    {
        return false;
    }
}
