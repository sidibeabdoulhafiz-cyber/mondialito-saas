<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Comment les qualifiés s'affrontent au premier tour du tableau final.
 * Dans tous les systèmes automatiques, deux équipes de la même poule ne se rencontrent jamais au premier tour.
 */
enum SystemeCroisement: string implements HasLabel
{
    case Rotation = 'rotation';
    case Jumelees = 'jumelees';
    case Miroir = 'miroir';
    case Classement = 'classement';
    case Protege = 'protege';
    case TetesDeSerie = 'tetes_serie';
    case Tirage = 'tirage';
    case Personnalise = 'personnalise';
    case Libre = 'libre';

    public function label(): string
    {
        return match ($this) {
            self::Rotation => 'Poule suivante (1er A contre 2e B, 1er B contre 2e C…)',
            self::Jumelees => 'Poules jumelées (A avec B, C avec D…)',
            self::Miroir => 'Poules en miroir (A avec la dernière poule…)',
            self::Classement => 'Classement général (meilleur contre moins bon)',
            self::Protege => 'Tableau protégé (les meilleurs séparés jusqu’au bout)',
            self::TetesDeSerie => 'Tirage avec têtes de série',
            self::Tirage => 'Tirage au sort intégral',
            self::Personnalise => 'Tableau défini par l’organisation (1er A contre 2e B…, puis QF1 contre QF3…)',
            self::Libre => 'Libre : l’organisation compose les duels',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function court(): string
    {
        return match ($this) {
            self::Rotation => 'poule suivante',
            self::Jumelees => 'poules jumelées',
            self::Miroir => 'poules en miroir',
            self::Classement => 'classement général',
            self::Protege => 'tableau protégé',
            self::TetesDeSerie => 'tirage avec têtes de série',
            self::Tirage => 'tirage au sort intégral',
            self::Personnalise => 'tableau défini par l’organisation',
            self::Libre => 'duels fixés par l’organisation',
        };
    }

    public function explication(): string
    {
        return match ($this) {
            self::Rotation => 'Le 1er de chaque poule affronte le 2e de la poule suivante : 1er A contre 2e B, 1er B contre 2e C, et le 1er de la dernière poule contre le 2e A. Les autres qualifiés (repêchés) affrontent les équipes restantes, les mieux classées contre les moins bien classées.',
            self::Jumelees => 'Les poules vont par deux : A avec B, C avec D… Le 1er A affronte le 2e B et le 1er B affronte le 2e A, chacun dans une moitié différente du tableau : les deux équipes d’une même poule ne peuvent se retrouver qu’en finale. Comme à la Coupe du monde.',
            self::Miroir => 'La première poule est associée à la dernière, la deuxième à l’avant-dernière… Le 1er A affronte le 2e de la dernière poule, le 1er de la dernière poule affronte le 2e A. Les équipes qui ne se sont jamais croisées se rencontrent.',
            self::Classement => 'Tous les qualifiés sont classés ensemble (points, puis différence de buts, puis buts marqués, en moyenne par match). Le meilleur affronte le moins bon, le 2e meilleur l’avant-dernier, et ainsi de suite.',
            self::Protege => 'Les qualifiés sont rangés du meilleur au moins bon (les 1ers de poule d’abord). Ils sont placés pour que les deux meilleurs ne puissent se rencontrer qu’en finale, les quatre meilleurs qu’en demi-finales. Le classement des poules est récompensé jusqu’au bout.',
            self::TetesDeSerie => 'Les 1ers de poule sont têtes de série : chacun reçoit par tirage au sort un adversaire parmi les autres qualifiés, jamais de sa propre poule. Deux têtes de série ne s’affrontent pas au premier tour.',
            self::Tirage => 'Toutes les affiches sont tirées au sort, seule règle : deux équipes de la même poule ne se rencontrent pas au premier tour.',
            self::Personnalise => 'L’organisation fixe à l’avance tout le tableau : qui affronte qui au premier tour (par exemple 1er A contre 2e B, 1er B contre 2e A…) et quels vainqueurs se retrouvent au tour suivant (vainqueur du quart 1 contre vainqueur du quart 3…). Le dessin du tableau montre chaque affiche.',
            self::Libre => 'L’organisation compose elle-même les duels du premier tour, par exemple après un tirage public lors de la réunion des présidents.',
        };
    }

    /** Le résultat dépend d'un tirage ou d'un choix : le schéma ne peut pas montrer les affiches exactes. */
    public function aleatoire(): bool
    {
        return in_array($this, [self::TetesDeSerie, self::Tirage, self::Libre], true);
    }
}
