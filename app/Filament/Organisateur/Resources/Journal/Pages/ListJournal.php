<?php

namespace App\Filament\Organisateur\Resources\Journal\Pages;

use App\Filament\Organisateur\Resources\Journal\JournalActionResource;
use Filament\Resources\Pages\ListRecords;

class ListJournal extends ListRecords
{
    protected static string $resource = JournalActionResource::class;
}
