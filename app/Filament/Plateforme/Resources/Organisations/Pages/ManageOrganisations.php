<?php

namespace App\Filament\Plateforme\Resources\Organisations\Pages;

use App\Filament\Plateforme\Resources\Organisations\OrganisationResource;
use Filament\Resources\Pages\ManageRecords;

class ManageOrganisations extends ManageRecords
{
    protected static string $resource = OrganisationResource::class;

    public function getSubheading(): ?string
    {
        return 'Validez les nouvelles organisations. Une organisation suspendue ne se gère plus ; ses pages publiques restent.';
    }
}
