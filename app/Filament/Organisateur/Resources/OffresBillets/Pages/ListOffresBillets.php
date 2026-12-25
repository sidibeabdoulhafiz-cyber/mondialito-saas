<?php

namespace App\Filament\Organisateur\Resources\OffresBillets\Pages;

use App\Filament\Organisateur\Resources\OffresBillets\OffreBilletResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOffresBillets extends ListRecords
{
    protected static string $resource = OffreBilletResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle offre')];
    }
}
