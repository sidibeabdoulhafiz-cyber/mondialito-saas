<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Poste d'un joueur dans l'effectif (football).
 */
enum PosteJoueur: string implements HasLabel
{
    case Gardien = 'gardien';
    case DefenseurCentral = 'defenseur_central';
    case LateralDroit = 'lateral_droit';
    case LateralGauche = 'lateral_gauche';
    case MilieuDefensif = 'milieu_defensif';
    case MilieuCentral = 'milieu_central';
    case MilieuOffensif = 'milieu_offensif';
    case AilierDroit = 'ailier_droit';
    case AilierGauche = 'ailier_gauche';
    case Attaquant = 'attaquant';

    public function getLabel(): string
    {
        return match ($this) {
            self::Gardien => 'Gardien de but',
            self::DefenseurCentral => 'Défenseur central',
            self::LateralDroit => 'Défenseur latéral droit',
            self::LateralGauche => 'Défenseur latéral gauche',
            self::MilieuDefensif => 'Milieu défensif',
            self::MilieuCentral => 'Milieu central',
            self::MilieuOffensif => 'Milieu offensif',
            self::AilierDroit => 'Ailier droit',
            self::AilierGauche => 'Ailier gauche',
            self::Attaquant => 'Attaquant de pointe',
        };
    }
}
