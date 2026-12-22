<?php

namespace App\Enums;

/**
 * Niveau de confiance d'une organisation (cahier des charges : niveaux basique et vérifié).
 */
enum NiveauOrganisation: string
{
    /** Accès accordé par la plateforme. */
    case Basique = 'basique';

    /** Identité de l'organisateur contrôlée par la plateforme : badge public. */
    case Verifie = 'verifie';

    public function libelle(): string
    {
        return match ($this) {
            self::Basique => 'Basique',
            self::Verifie => 'Vérifié',
        };
    }
}
