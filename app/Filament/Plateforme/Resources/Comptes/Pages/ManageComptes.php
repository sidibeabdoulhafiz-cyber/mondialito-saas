<?php

namespace App\Filament\Plateforme\Resources\Comptes\Pages;

use App\Filament\Plateforme\Resources\Comptes\CompteResource;
use Filament\Resources\Pages\ManageRecords;

class ManageComptes extends ManageRecords
{
    protected static string $resource = CompteResource::class;

    public function getSubheading(): ?string
    {
        return 'Suppression d’un compte sur demande : sans historique il disparaît ; sinon il est anonymisé et ses traces (votes, équipes, articles) restent.';
    }
}
