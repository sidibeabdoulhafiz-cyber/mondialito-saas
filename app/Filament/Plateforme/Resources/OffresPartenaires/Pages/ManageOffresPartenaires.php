<?php

namespace App\Filament\Plateforme\Resources\OffresPartenaires\Pages;

use App\Filament\Plateforme\Resources\OffresPartenaires\OffrePartenaireResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageOffresPartenaires extends ManageRecords
{
    protected static string $resource = OffrePartenaireResource::class;

    public function getSubheading(): ?string
    {
        return 'Ce que vos partenaires offrent aux organisateurs. Ils le voient dans « Avantages et parrainage ».';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle offre')];
    }
}
