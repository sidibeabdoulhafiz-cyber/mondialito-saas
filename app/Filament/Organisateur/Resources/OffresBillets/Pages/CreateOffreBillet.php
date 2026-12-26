<?php

namespace App\Filament\Organisateur\Resources\OffresBillets\Pages;

use App\Filament\Organisateur\Resources\OffresBillets\OffreBilletResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOffreBillet extends CreateRecord
{
    protected static string $resource = OffreBilletResource::class;

    protected static ?string $title = 'Nouvelle offre de billets';

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
