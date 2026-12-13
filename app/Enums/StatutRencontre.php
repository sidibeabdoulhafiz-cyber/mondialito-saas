<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Statut d'un match (repris de Mondialito Sports : StatutFixture).
 */
enum StatutRencontre: string implements HasColor, HasLabel
{
    case Planifie = 'planifie';

    case EnCours = 'en_cours';

    case Termine = 'termine';

    case Reporte = 'reporte';

    /** Le match ne compte pas au classement. */
    case Annule = 'annule';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planifie => 'À venir',
            self::EnCours => 'En cours',
            self::Termine => 'Terminé',
            self::Reporte => 'Reporté',
            self::Annule => 'Annulé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planifie => 'gray',
            self::EnCours => 'success',
            self::Termine => 'info',
            self::Reporte => 'warning',
            self::Annule => 'danger',
        };
    }

    /**
     * Un match en cours ou terminé a commencé : sa poule ne change plus.
     */
    public function aCommence(): bool
    {
        return in_array($this, [self::EnCours, self::Termine], true);
    }
}
