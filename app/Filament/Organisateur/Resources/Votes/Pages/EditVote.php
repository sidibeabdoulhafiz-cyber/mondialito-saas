<?php

namespace App\Filament\Organisateur\Resources\Votes\Pages;

use App\Filament\Organisateur\Resources\Votes\VoteResource;
use Filament\Resources\Pages\EditRecord;

class EditVote extends EditRecord
{
    protected static string $resource = VoteResource::class;

    protected function getHeaderActions(): array
    {
        return [VoteResource::actionPublier(), VoteResource::actionPartager()];
    }
}
