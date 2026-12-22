<?php

namespace App\Filament\Organisateur\Resources\Circuits\Pages;

use App\Filament\Organisateur\Resources\Circuits\CircuitResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCircuits extends ManageRecords
{
    protected static string $resource = CircuitResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau circuit')];
    }
}
