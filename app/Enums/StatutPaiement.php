<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatutPaiement: string implements HasColor, HasLabel
{
    case EnAttente = 'en_attente';
    case Valide = 'valide';
    case Annule = 'annule';
    case Rembourse = 'rembourse';

    public function getLabel(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente de paiement',
            self::Valide => 'Payé',
            self::Annule => 'Annulé',
            self::Rembourse => 'Remboursé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::EnAttente => 'warning',
            self::Valide => 'success',
            self::Annule, self::Rembourse => 'gray',
        };
    }
}
