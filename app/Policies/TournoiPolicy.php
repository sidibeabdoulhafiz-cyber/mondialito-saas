<?php

namespace App\Policies;

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutTournoi;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;

/**
 * Le staff de l'organisation voit ses tournois ; seuls propriétaire et administrateurs les créent et les règlent.
 */
class TournoiPolicy
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function viewAny(User $user): bool
    {
        return $this->role($user, $this->organisationCourante->get())?->estStaff() ?? false;
    }

    public function view(User $user, Tournoi $tournoi): bool
    {
        return $this->role($user, $tournoi->organisation)?->estStaff() ?? false;
    }

    public function create(User $user): bool
    {
        $organisation = $this->organisationCourante->get();

        return ($this->role($user, $organisation)?->peutAdministrer() ?? false) && $organisation->aLaFonction(Fonction::CreationTournoi);
    }

    public function update(User $user, Tournoi $tournoi): bool
    {
        return $this->role($user, $tournoi->organisation)?->peutAdministrer() ?? false;
    }

    public function changerStatut(User $user, Tournoi $tournoi): bool
    {
        return $this->update($user, $tournoi);
    }

    /**
     * Seul un brouillon se supprime : un tournoi lancé s'annule, son historique est gardé.
     */
    public function delete(User $user, Tournoi $tournoi): bool
    {
        return $tournoi->statut === StatutTournoi::Brouillon && $this->update($user, $tournoi);
    }

    private function role(User $user, ?Organisation $organisation): ?RoleOrganisation
    {
        return $organisation?->roleDe($user);
    }
}
