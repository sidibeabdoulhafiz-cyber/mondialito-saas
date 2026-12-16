<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Type de but (repris de Mondialito Sports). Un « contre son camp » compte pour l'adversaire du joueur.
 */
enum TypeBut: string implements HasLabel
{
    case Normal = 'normal';

    case Penalty = 'penalty';

    case ContreSonCamp = 'csc';

    public function getLabel(): string
    {
        return match ($this) {
            self::Normal => 'But',
            self::Penalty => 'Penalty',
            self::ContreSonCamp => 'Contre son camp',
        };
    }
}
