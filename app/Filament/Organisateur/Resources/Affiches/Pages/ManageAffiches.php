<?php

namespace App\Filament\Organisateur\Resources\Affiches\Pages;

use App\Filament\Organisateur\Resources\Affiches\AfficheResource;
use Filament\Resources\Pages\ManageRecords;

class ManageAffiches extends ManageRecords
{
    protected static string $resource = AfficheResource::class;

    public function getSubheading(): ?string
    {
        return 'Choisissez un modèle : votre logo, vos couleurs et vos matchs se placent tout seuls.';
    }

    protected function getHeaderActions(): array
    {
        return [AfficheResource::actionCreer()];
    }
}
