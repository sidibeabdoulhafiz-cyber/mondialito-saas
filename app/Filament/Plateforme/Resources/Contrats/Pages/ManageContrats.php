<?php

namespace App\Filament\Plateforme\Resources\Contrats\Pages;

use App\Filament\Plateforme\Resources\Contrats\ContratResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageContrats extends ManageRecords
{
    protected static string $resource = ContratResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Préparer une version')->modalWidth('5xl')];
    }
}
