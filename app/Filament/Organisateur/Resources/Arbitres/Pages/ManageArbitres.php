<?php

namespace App\Filament\Organisateur\Resources\Arbitres\Pages;

use App\Filament\Organisateur\Resources\Arbitres\ArbitreResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageArbitres extends ManageRecords
{
    protected static string $resource = ArbitreResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Ajouter un arbitre'),
        ];
    }
}
