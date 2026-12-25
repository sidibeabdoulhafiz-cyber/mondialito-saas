<?php

namespace App\Filament\Plateforme\Resources\Conceptions\Pages;

use App\Filament\Plateforme\Resources\Conceptions\ConceptionResource;
use Filament\Resources\Pages\ManageRecords;

class ManageConceptions extends ManageRecords
{
    protected static string $resource = ConceptionResource::class;

    public function getSubheading(): ?string
    {
        return 'Les plus anciennes sans réponse d’abord.';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
