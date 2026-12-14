<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Carton (repris de Mondialito Sports). Le barème du fair-play du tournoi donne les points de pénalité.
 */
enum TypeCarton: string implements HasColor, HasLabel
{
    case Jaune = 'jaune';

    /** Deuxième jaune du match : le joueur est exclu. */
    case DeuxiemeJaune = 'jaune_rouge';

    case Rouge = 'rouge';

    public function getLabel(): string
    {
        return match ($this) {
            self::Jaune => 'Carton jaune',
            self::DeuxiemeJaune => 'Deuxième jaune (exclusion)',
            self::Rouge => 'Carton rouge',
        };
    }

    public function getColor(): string
    {
        return $this === self::Jaune ? 'warning' : 'danger';
    }

    public function exclut(): bool
    {
        return $this !== self::Jaune;
    }
}
