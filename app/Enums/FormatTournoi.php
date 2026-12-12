<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Déroulement de la compétition. Dans Mondialito Sports, c'était deux réglages (format_competition puis
 * mode_elimination) ; le SaaS les réunit en un seul choix.
 */
enum FormatTournoi: string implements HasDescription, HasLabel
{
    case PoulesEtPhaseFinale = 'poules';
    case EliminationDirecte = 'elimination';
    case TourParTour = 'tour_par_tour';
    case Challenge = 'challenge';
    case Personnalise = 'personnalise';

    public function getLabel(): string
    {
        return match ($this) {
            self::PoulesEtPhaseFinale => 'Poules puis phase finale',
            self::EliminationDirecte => 'Élimination directe classique',
            self::TourParTour => 'Tour par tour (24 → 12 → 6 → 3…)',
            self::Challenge => 'Format Challenge',
            self::Personnalise => 'Format personnalisé',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::PoulesEtPhaseFinale => 'Les équipes jouent en poules, les meilleures de chaque poule vont au tableau final.',
            self::EliminationDirecte => 'Un tableau fixe dès le premier tour, avec têtes de série.',
            self::TourParTour => 'Un tirage entre les qualifiées à chaque tour.',
            self::Challenge => '1er tour, les meilleures qualifiées directement pour les quarts, les autres en barrages.',
            self::Personnalise => 'Vous construisez les étapes.',
        };
    }

    public function aDesPoules(): bool
    {
        return $this === self::PoulesEtPhaseFinale;
    }

    /**
     * Conduit tour après tour par le moteur de compétition (un tirage par tour).
     */
    public function estParTours(): bool
    {
        return in_array($this, [self::TourParTour, self::Challenge, self::Personnalise], true);
    }

    /**
     * Décrit par une suite d'étapes (tournois.etapes).
     */
    public function estParEtapes(): bool
    {
        return in_array($this, [self::Challenge, self::Personnalise], true);
    }

    /**
     * Nombre maximal d'équipes accepté par le format.
     */
    public function maxEquipes(): int
    {
        return $this === self::EliminationDirecte ? 64 : 128;
    }
}
