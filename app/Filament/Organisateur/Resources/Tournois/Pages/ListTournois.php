<?php

namespace App\Filament\Organisateur\Resources\Tournois\Pages;

use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTournois extends ListRecords
{
    protected static string $resource = TournoiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Créer un tournoi'),
        ];
    }
}
