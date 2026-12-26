<?php

namespace App\Enums;

/**
 * Visuels numériques conçus par la plateforme à la demande d'un organisateur.
 */
enum TypeConception: string
{
    case Tournoi = 'tournoi';
    case Match = 'match';
    case Poules = 'poules';
    case Resultat = 'resultat';
    case Stars = 'stars';
    case Partenaires = 'partenaires';
    case Remerciement = 'remerciement';

    public function libelle(): string
    {
        return match ($this) {
            self::Tournoi => 'Affiche du tournoi',
            self::Match => 'Affiche de match',
            self::Poules => 'Poules et calendrier',
            self::Resultat => 'Résultat',
            self::Stars => 'Mur des stars',
            self::Partenaires => 'Affiche ou fiche des partenaires',
            self::Remerciement => 'Fiche de remerciement',
        };
    }
}
