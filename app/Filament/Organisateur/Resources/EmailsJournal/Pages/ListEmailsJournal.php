<?php

namespace App\Filament\Organisateur\Resources\EmailsJournal\Pages;

use App\Filament\Organisateur\Resources\EmailsJournal\EmailJournalResource;
use Filament\Resources\Pages\ListRecords;

class ListEmailsJournal extends ListRecords
{
    protected static string $resource = EmailJournalResource::class;

    public function getSubheading(): ?string
    {
        return 'Les e-mails envoyés par votre organisation, et les échecs à reprendre. Leur contenu n’est pas conservé.';
    }
}
