<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum FormatTournoi: string implements HasDescription, HasLabel
{
    case PoulesEtPhaseFinale = 'poules';
    case EliminationDirecte = 'elimination';
    case Challenge = 'challenge';
    case Personnalise = 'personnalise';

    public function getLabel(): string
    {
        return match ($this) {
            self::PoulesEtPhaseFinale => 'Poules puis phase finale',
            self::EliminationDirecte => 'Élimination directe',
            self::Challenge => 'Challenge',
            self::Personnalise => 'Personnalisé',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::PoulesEtPhaseFinale => 'Les équipes jouent en poules, les meilleures de chaque poule vont au tableau final.',
            self::EliminationDirecte => 'Un tableau dès le premier tour : le perdant est éliminé.',
            self::Challenge => 'Élimination tour par tour, avec un tirage à chaque étape.',
            self::Personnalise => 'Une suite d\'étapes définie par l\'organisation.',
        };
    }

    public function aDesPoules(): bool
    {
        return $this === self::PoulesEtPhaseFinale;
    }
}
