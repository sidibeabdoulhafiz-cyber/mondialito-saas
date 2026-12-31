<?php

namespace App\Filament\Plateforme\Resources\Comptes\Pages;

use App\Filament\Plateforme\Resources\Comptes\CompteResource;
use Filament\Resources\Pages\ManageRecords;

class ManageComptes extends ManageRecords
{
    protected static string $resource = CompteResource::class;

    public function getSubheading(): ?string
    {
        return 'Bloquez un accès, nommez un super administrateur ou supprimez un compte sur demande. Un compte qui a un historique est anonymisé : ses votes, équipes et articles restent.';
    }
}
