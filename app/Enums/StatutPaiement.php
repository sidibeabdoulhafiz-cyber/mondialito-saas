<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatutPaiement: string implements HasColor, HasLabel
{
    case EnAttente = 'en_attente';

    /** Reçu Wave envoyé par le client : un administrateur le compare avec son compte Wave. */
    case EnVerification = 'en_verification';

    /** Reçu refusé : le client peut en renvoyer un. */
    case Refuse = 'refuse';
    case Valide = 'valide';
    case Annule = 'annule';
    case Rembourse = 'rembourse';

    public function getLabel(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente de paiement',
            self::EnVerification => 'Reçu à vérifier',
            self::Refuse => 'Reçu refusé',
            self::Valide => 'Payé',
            self::Annule => 'Annulé',
            self::Rembourse => 'Remboursé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::EnAttente, self::EnVerification => 'warning',
            self::Refuse => 'danger',
            self::Valide => 'success',
            self::Annule, self::Rembourse => 'gray',
        };
    }

    /**
     * L'achat attend encore son argent.
     *
     * @return list<self>
     */
    public static function ouverts(): array
    {
        return [self::EnAttente, self::EnVerification, self::Refuse];
    }

    /**
     * Le client peut encore payer, ou envoyer son reçu.
     *
     * @return list<self>
     */
    public static function aPayer(): array
    {
        return [self::EnAttente, self::Refuse];
    }
}
