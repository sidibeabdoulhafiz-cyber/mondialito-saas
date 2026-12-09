<?php

namespace App\Enums;

enum StatutOrganisation: string
{
    /** Créée par l'organisateur, en attente de validation par la plateforme. */
    case EnAttente = 'en_attente';

    /** Validée : pages publiques visibles. */
    case Active = 'active';

    /** Suspendue par la plateforme : gestion fermée, pages publiques et historique consultables. */
    case Suspendue = 'suspendue';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Active => 'Active',
            self::Suspendue => 'Suspendue',
        };
    }

    public function permetLaGestion(): bool
    {
        return $this !== self::Suspendue;
    }

    public function estVisibleDuPublic(): bool
    {
        return $this !== self::EnAttente;
    }
}
