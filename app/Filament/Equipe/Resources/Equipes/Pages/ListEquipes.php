<?php

namespace App\Filament\Equipe\Resources\Equipes\Pages;

use App\Filament\Equipe\Resources\Equipes\EquipeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEquipes extends ListRecords
{
    protected static string $resource = EquipeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Inscrire une équipe'),
        ];
    }
}
