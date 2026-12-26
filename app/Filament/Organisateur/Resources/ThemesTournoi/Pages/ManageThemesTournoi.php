<?php

namespace App\Filament\Organisateur\Resources\ThemesTournoi\Pages;

use App\Filament\Organisateur\Resources\ThemesTournoi\ThemeTournoiResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageThemesTournoi extends ManageRecords
{
    protected static string $resource = ThemeTournoiResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau thème')];
    }
}
