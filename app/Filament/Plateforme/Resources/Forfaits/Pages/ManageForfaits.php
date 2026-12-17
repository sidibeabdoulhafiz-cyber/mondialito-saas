<?php

namespace App\Filament\Plateforme\Resources\Forfaits\Pages;

use App\Filament\Plateforme\Resources\Forfaits\ForfaitResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageForfaits extends ManageRecords
{
    protected static string $resource = ForfaitResource::class;

    public function getSubheading(): ?string
    {
        return 'Prix, limites et fonctions de chaque forfait. Une limite vide veut dire illimité. Une organisation sans forfait (pilote) a tout, sans limite.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau forfait')->modalWidth('3xl')];
    }
}
