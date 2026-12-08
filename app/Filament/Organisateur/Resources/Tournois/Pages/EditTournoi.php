<?php

namespace App\Filament\Organisateur\Resources\Tournois\Pages;

use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\EditRecord;

class EditTournoi extends EditRecord
{
    protected static string $resource = TournoiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(TournoiResource::actionsDeStatut())
                ->label('Statut')
                ->button(),
        ];
    }
}
