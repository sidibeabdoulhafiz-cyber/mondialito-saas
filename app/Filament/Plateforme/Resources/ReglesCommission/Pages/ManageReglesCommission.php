<?php

namespace App\Filament\Plateforme\Resources\ReglesCommission\Pages;

use App\Filament\Plateforme\Resources\ReglesCommission\RegleCommissionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReglesCommission extends ManageRecords
{
    protected static string $resource = RegleCommissionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter une règle')];
    }
}
