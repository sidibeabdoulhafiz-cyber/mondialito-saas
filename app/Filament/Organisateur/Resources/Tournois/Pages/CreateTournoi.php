<?php

namespace App\Filament\Organisateur\Resources\Tournois\Pages;

use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTournoi extends CreateRecord
{
    protected static string $resource = TournoiResource::class;

    protected static ?string $title = 'Nouveau tournoi';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
