<?php

namespace App\Filament\Organisateur\Resources\Actualites\Pages;

use App\Filament\Organisateur\Resources\Actualites\ActualiteResource;
use Filament\Resources\Pages\CreateRecord;

class CreateActualite extends CreateRecord
{
    protected static string $resource = ActualiteResource::class;

    protected static ?string $title = 'Nouvel article';
}
