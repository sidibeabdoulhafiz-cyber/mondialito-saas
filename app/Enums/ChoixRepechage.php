<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Comment compléter le tableau final quand les qualifiés directs ne remplissent pas 2, 4, 8, 16 ou 32 places.
 * Les candidats sont les équipes classées juste après la ligne de qualification (les « suivants » de chaque poule).
 */
enum ChoixRepechage: string implements HasLabel
{
    case MeilleursSuivants = 'best4e';
    case Tirage = 'tirage';
    case MeilleureAttaque = 'attaque';
    case FairPlay = 'fair_play';
    case MeilleureDefense = 'defense';
    case PlusDeVictoires = 'victoires';
    case Barrage = 'barrage';

    public function label(): string
    {
        return match ($this) {
            self::MeilleursSuivants => 'Meilleurs suivants (points, puis différence de buts)',
            self::Tirage => 'Tirage au sort',
            self::MeilleureAttaque => 'Meilleure attaque',
            self::FairPlay => 'Fair-play (le moins de cartons)',
            self::MeilleureDefense => 'Meilleure défense (le moins de buts encaissés)',
            self::PlusDeVictoires => 'Le plus de victoires',
            self::Barrage => 'Match de barrage',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    /** Titre court, pour les schémas et les règles affichées aux présidents. */
    public function court(): string
    {
        return match ($this) {
            self::MeilleursSuivants => 'meilleurs suivants',
            self::Tirage => 'tirage au sort',
            self::MeilleureAttaque => 'meilleure attaque',
            self::FairPlay => 'fair-play',
            self::MeilleureDefense => 'meilleure défense',
            self::PlusDeVictoires => 'nombre de victoires',
            self::Barrage => 'barrage',
        };
    }

    /** Règle expliquée simplement. */
    public function explication(): string
    {
        return match ($this) {
            self::MeilleursSuivants => 'On compare les équipes classées juste après les qualifiés de chaque poule : le plus de points, puis la meilleure différence de buts, puis le plus de buts marqués, puis le moins de cartons. Les meilleures prennent les places libres.',
            self::Tirage => 'Les équipes classées juste après les qualifiés de chaque poule sont tirées au sort pour les places libres. Le tirage est fait une seule fois par l’organisation.',
            self::MeilleureAttaque => 'Parmi les équipes classées juste après les qualifiés, celles qui ont marqué le plus de buts prennent les places libres. Égalité : différence de buts, puis points. Récompense le jeu offensif.',
            self::FairPlay => 'Parmi les équipes classées juste après les qualifiés, celles qui ont le moins de points de discipline prennent les places libres (carton jaune = 1 point, carton rouge = 3 points). Égalité : points, puis différence de buts. Récompense le jeu propre.',
            self::MeilleureDefense => 'Parmi les équipes classées juste après les qualifiés, celles qui ont encaissé le moins de buts prennent les places libres. Égalité : points, puis différence de buts. Calculé automatiquement, sans match supplémentaire.',
            self::PlusDeVictoires => 'Parmi les équipes classées juste après les qualifiés, celles qui ont gagné le plus de matchs prennent les places libres. Égalité : différence de buts, puis buts marqués. Calculé automatiquement, sans match supplémentaire.',
            self::Barrage => 'Les meilleures équipes classées juste après les qualifiés jouent un match de barrage (la meilleure contre la moins bonne). Le vainqueur est qualifié. Match nul : tirs au but, et l’organisation enregistre le vainqueur.',
        };
    }
}
