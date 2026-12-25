<?php

namespace App\Filament\Organisateur\Resources\CodesVente\Pages;

use App\Filament\Organisateur\Resources\CodesVente\CodeVenteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCodesVente extends ManageRecords
{
    protected static string $resource = CodeVenteResource::class;

    public function getSubheading(): ?string
    {
        return 'Vos clients les saisissent en achetant leurs billets.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Créer un code')];
    }
}
