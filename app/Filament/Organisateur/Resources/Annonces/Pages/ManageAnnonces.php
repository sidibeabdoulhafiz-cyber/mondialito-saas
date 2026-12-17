<?php

namespace App\Filament\Organisateur\Resources\Annonces\Pages;

use App\Filament\Organisateur\Resources\Annonces\AnnonceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAnnonces extends ManageRecords
{
    protected static string $resource = AnnonceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle annonce')];
    }
}
