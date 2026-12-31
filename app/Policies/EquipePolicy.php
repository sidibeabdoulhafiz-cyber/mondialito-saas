<?php

namespace App\Policies;

use App\Enums\RoleOrganisation;
use App\Models\DemandePresidence;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\User;
use App\Support\OrganisationCourante;

/**
 * Le staff de l'organisation voit toutes les équipes ; propriétaire et administrateurs décident des inscriptions.
 * Un président voit et retire ses propres inscriptions, et en envoie de nouvelles. Un compte sans rôle inscrit sa première
 * équipe sans demande préalable, sauf si l'organisation l'a refusé.
 */
class EquipePolicy
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function viewAny(User $user): bool
    {
        $role = $this->role($user, $this->organisationCourante->get());

        return ($role?->estStaff() ?? false) || $this->create($user);
    }

    public function view(User $user, Equipe $equipe): bool
    {
        return $this->estSonPresident($user, $equipe)
            || ($this->role($user, $equipe->organisation)?->estStaff() ?? false);
    }

    public function create(User $user): bool
    {
        $organisation = $this->organisationCourante->get();

        return $organisation !== null && DemandePresidence::peutInscrire($user, $organisation);
    }

    public function update(User $user, Equipe $equipe): bool
    {
        return $this->role($user, $equipe->organisation)?->peutAdministrer() ?? false;
    }

    /**
     * Décider des inscriptions de l'organisation courante (validation en lot).
     */
    public function decider(User $user): bool
    {
        return $this->role($user, $this->organisationCourante->get())?->peutAdministrer() ?? false;
    }

    public function changerStatut(User $user, Equipe $equipe): bool
    {
        return $this->update($user, $equipe);
    }

    /**
     * Seule une inscription encore à valider se supprime, par son président ou par l'organisation.
     */
    public function delete(User $user, Equipe $equipe): bool
    {
        return $equipe->motifNonAnnulable() === null
            && ($this->estSonPresident($user, $equipe) || $this->update($user, $equipe));
    }

    private function estSonPresident(User $user, Equipe $equipe): bool
    {
        return (int) $equipe->president_id === (int) $user->getKey()
            && $this->role($user, $equipe->organisation) === RoleOrganisation::PresidentEquipe;
    }

    private function role(User $user, ?Organisation $organisation): ?RoleOrganisation
    {
        return $organisation?->roleDe($user);
    }
}
