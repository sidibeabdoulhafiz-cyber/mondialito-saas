<?php

namespace App\Filament\Support;

use Filament\Support\Contracts\HasLabel;

/**
 * Rubriques des menus de gestion, dans leur ordre d'affichage.
 */
enum Rubrique: string implements HasLabel
{
    case Tournois = 'Tournois';
    case Equipes = 'Équipes';
    case Ventes = 'Billets, votes et argent';
    case PagePublique = 'Page publique et communication';
    case Organisateurs = 'Organisateurs';
    case Facturation = 'Forfaits et facturation';
    case Affiches = 'Affiches';
    case Reglages = 'Réglages';

    public function getLabel(): string
    {
        return $this->value;
    }
}
