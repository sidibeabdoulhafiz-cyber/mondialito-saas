<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Statut de l'inscription d'une équipe à un tournoi, décidé par l'organisation.
 */
enum StatutEquipe: string implements HasColor, HasLabel
{
    /** Inscription envoyée par le président : l'organisation doit la valider. */
    case EnAttente = 'en_attente';

    /** Tournoi complet : l'équipe prendra la prochaine place libre. */
    case ListeAttente = 'liste_attente';

    /** Inscription validée : l'équipe apparaît sur le site. */
    case Inscrite = 'inscrite';

    case Refusee = 'refusee';

    /** L'équipe ne joue plus ; son effectif est figé. */
    case Disqualifiee = 'disqualifiee';

    public function getLabel(): string
    {
        return match ($this) {
            self::EnAttente => 'À valider',
            self::ListeAttente => 'Liste d’attente',
            self::Inscrite => 'Inscrite',
            self::Refusee => 'Refusée',
            self::Disqualifiee => 'Disqualifiée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::EnAttente => 'warning',
            self::ListeAttente => 'info',
            self::Inscrite => 'success',
            self::Refusee => 'danger',
            self::Disqualifiee => 'gray',
        };
    }

    /**
     * L'équipe occupe une place du tournoi : inscrite, ou en attente de validation.
     */
    public function occupeUnePlace(): bool
    {
        return in_array($this, [self::EnAttente, self::Inscrite], true);
    }

    public function peutPasserA(self $nouveau): bool
    {
        return match ($nouveau) {
            self::Inscrite, self::Refusee, self::EnAttente => $this !== $nouveau,
            self::Disqualifiee => $this === self::Inscrite,
            // On n'y entre qu'à l'inscription, quand le tournoi est complet.
            self::ListeAttente => false,
        };
    }
}
