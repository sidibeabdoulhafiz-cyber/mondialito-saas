<?php

namespace App\Filament\Plateforme\Resources\Carrieres\Pages;

use App\Filament\Plateforme\Resources\Carrieres\SportifResource;
use Filament\Resources\Pages\ManageRecords;

class ManageSportifs extends ManageRecords
{
    protected static string $resource = SportifResource::class;

    public function getSubheading(): ?string
    {
        return 'Un sportif garde sa carrière d’un tournoi et d’une organisation à l’autre. Deux homonymes ne sont jamais fusionnés automatiquement.';
    }
}
