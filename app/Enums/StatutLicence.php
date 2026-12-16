<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * État d'une licence de joueur (repris de Mondialito Sports).
 */
enum StatutLicence: string implements HasColor, HasLabel
{
    case Active = 'active';

    case Suspendue = 'suspendu';

    case Expiree = 'expire';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspendue => 'Suspendue',
            self::Expiree => 'Expirée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Suspendue => 'danger',
            self::Expiree => 'gray',
        };
    }
}
