<?php

namespace App\Support;

use App\Enums\Fonction;
use App\Models\Organisation;

/**
 * Le SaaS ne sert qu'aux tournois : la rubrique « Actualités » (reprise de Mondialito Sports) est fermée. Ses articles
 * restent en base ; ACTUALITES_OUVERTES=true la rouvre partout.
 */
final class Actualites
{
    public static function ouvertes(?Organisation $organisation): bool
    {
        return config('app.actualites') && $organisation?->aLaFonction(Fonction::PagePublique);
    }
}
