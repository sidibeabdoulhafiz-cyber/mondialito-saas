<?php

namespace App\Filament\Support;

use Illuminate\Support\Str;

/**
 * Titres à la française : une majuscule au premier mot seulement (« Registre des ventes »), au lieu d'une à chaque mot.
 */
trait TitresEnFrancais
{
    public static function getTitleCaseModelLabel(): string
    {
        return Str::ucfirst(static::getModelLabel());
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
