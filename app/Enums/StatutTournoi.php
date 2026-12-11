<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Cycle de vie d'un tournoi : Brouillon → Ouvert → En cours → Terminé ; Annulé possible avant la fin.
 */
enum StatutTournoi: string implements HasColor, HasLabel
{
    /** Créé, en préparation : invisible du public. */
    case Brouillon = 'brouillon';

    /** Inscriptions ouvertes : le format est figé. */
    case Ouvert = 'ouvert';

    /** Compétition en cours de jeu. */
    case EnCours = 'en_cours';

    case Termine = 'termine';

    /** Annulé : n'apparaît plus sur le site. */
    case Annule = 'annule';

    public function getLabel(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Ouvert => 'Inscriptions ouvertes',
            self::EnCours => 'En cours',
            self::Termine => 'Terminé',
            self::Annule => 'Annulé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Brouillon, self::Termine => 'gray',
            self::Ouvert => 'success',
            self::EnCours => 'info',
            self::Annule => 'danger',
        };
    }

    public function estPublic(): bool
    {
        return ! in_array($this, [self::Brouillon, self::Annule], true);
    }

    /**
     * Une fois les inscriptions ouvertes, le nombre d'équipes, de qualifiés et le repêchage ne changent plus.
     */
    public function formatModifiable(): bool
    {
        return $this === self::Brouillon;
    }

    /**
     * Le règlement (départage, matchs nuls, règles par phase) est publié avant le premier match : il reste
     * modifiable pendant les inscriptions, plus après le démarrage.
     */
    public function reglementModifiable(): bool
    {
        return in_array($this, [self::Brouillon, self::Ouvert], true);
    }

    /**
     * @return list<self>
     */
    public function statutsSuivantsPossibles(): array
    {
        return match ($this) {
            self::Brouillon => [self::Ouvert, self::EnCours, self::Annule],
            self::Ouvert => [self::EnCours, self::Annule],
            self::EnCours => [self::Termine, self::Annule],
            // Rouvrir un tournoi terminé, pour corriger un résultat.
            self::Termine => [self::EnCours],
            self::Annule => [],
        };
    }

    public function peutPasserA(self $statut): bool
    {
        return in_array($statut, $this->statutsSuivantsPossibles(), true);
    }
}
