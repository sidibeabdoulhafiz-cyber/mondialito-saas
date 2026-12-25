<?php

namespace App\Enums;

/**
 * Rôle d'une personne au sein d'une organisation.
 *
 * Un compte est unique sur toute la plateforme ; ses rôles sont donnés par organisation.
 * Sans rôle dans une organisation, une personne y est simple spectateur.
 */
enum RoleOrganisation: string
{
    case Proprietaire = 'proprietaire';
    case Administrateur = 'administrateur';
    case GestionnaireMatch = 'gestionnaire_match';
    case Controleur = 'controleur';
    case PresidentEquipe = 'president_equipe';

    public function libelle(): string
    {
        return match ($this) {
            self::Proprietaire => 'Propriétaire',
            self::Administrateur => 'Administrateur',
            self::GestionnaireMatch => 'Gestionnaire de match',
            self::Controleur => 'Contrôleur',
            self::PresidentEquipe => 'Président d\'équipe',
        };
    }

    /**
     * Le rôle donne-t-il accès au back-office de l'organisation ?
     */
    public function estStaff(): bool
    {
        return $this !== self::PresidentEquipe;
    }

    /**
     * Le rôle peut-il régler l'organisation (tournois, staff, marque) ?
     */
    public function peutAdministrer(): bool
    {
        return in_array($this, [self::Proprietaire, self::Administrateur], true);
    }

    /**
     * Le rôle peut-il contrôler billets et licences à l'entrée ?
     */
    public function peutControler(): bool
    {
        return $this === self::Controleur || $this->peutAdministrer();
    }

    /**
     * @return list<self>
     */
    public static function rolesStaff(): array
    {
        return array_values(array_filter(self::cases(), fn (self $role): bool => $role->estStaff()));
    }
}
