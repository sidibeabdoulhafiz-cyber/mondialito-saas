<?php

namespace App\Filament\Organisateur\Resources\Votes\Pages;

use App\Filament\Organisateur\Resources\Votes\VoteResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVote extends CreateRecord
{
    protected static string $resource = VoteResource::class;

    protected static ?string $title = 'Nouveau vote';

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
