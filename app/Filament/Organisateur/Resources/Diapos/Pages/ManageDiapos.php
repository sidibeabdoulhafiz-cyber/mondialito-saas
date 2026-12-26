<?php

namespace App\Filament\Organisateur\Resources\Diapos\Pages;

use App\Filament\Organisateur\Resources\Diapos\DiapoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDiapos extends ManageRecords
{
    protected static string $resource = DiapoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle diapositive')];
    }
}
