<?php

namespace App\Enums;

/**
 * Affiches que la plateforme dessine seule (studio).
 */
enum TypeAffiche: string
{
    case Match = 'match';
    case Resultat = 'resultat';
    case Programme = 'programme';
    case Poules = 'poules';
    case Classement = 'classement';
    case Tableau = 'tableau';
    case Tournoi = 'tournoi';
    case Partenaires = 'partenaires';
    case Remerciement = 'remerciement';

    public function libelle(): string
    {
        return match ($this) {
            self::Match => 'Affiche de match',
            self::Resultat => 'Affiche de résultat',
            self::Programme => 'Programme des matchs',
            self::Poules => 'Les poules',
            self::Classement => 'Classement',
            self::Tableau => 'Tableau final',
            self::Tournoi => 'Affiche du tournoi',
            self::Partenaires => 'Affiche des partenaires',
            self::Remerciement => 'Affiche de remerciement',
        };
    }

    public function demandeUnMatch(): bool
    {
        return $this === self::Match || $this === self::Resultat;
    }

    /**
     * Affiche sans photo, faite de lignes : programme, poules, classement, tableau, partenaires.
     */
    public function estUneListe(): bool
    {
        return in_array($this, [self::Programme, self::Poules, self::Classement, self::Tableau, self::Partenaires], true);
    }

    public function accepteUnePoule(): bool
    {
        return in_array($this, [self::Programme, self::Poules, self::Classement], true);
    }

    /**
     * Les partenaires sont le sujet de l'affiche, pas une bande en bas.
     */
    public function montreLesPartenaires(): bool
    {
        return $this === self::Partenaires;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $type): array => [$type->value => $type->libelle()])->all();
    }
}
