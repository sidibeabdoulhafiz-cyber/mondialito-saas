<?php

namespace App\Filament\Organisateur\Resources\Votes\Pages;

use App\Filament\Organisateur\Resources\Votes\VoteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVotes extends ListRecords
{
    protected static string $resource = VoteResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau vote')];
    }
}
