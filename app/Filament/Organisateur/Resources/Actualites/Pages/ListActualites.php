<?php

namespace App\Filament\Organisateur\Resources\Actualites\Pages;

use App\Filament\Organisateur\Resources\Actualites\ActualiteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListActualites extends ListRecords
{
    protected static string $resource = ActualiteResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle actualité')];
    }
}
