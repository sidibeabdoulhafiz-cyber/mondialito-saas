<?php

namespace App\Filament\Organisateur\Resources\DemandesContact\Pages;

use App\Filament\Organisateur\Resources\DemandesContact\DemandeContactResource;
use Filament\Resources\Pages\ManageRecords;

class ManageDemandesContact extends ManageRecords
{
    protected static string $resource = DemandeContactResource::class;

    public function getSubheading(): ?string
    {
        return 'Messages envoyés depuis la page « Contact » de votre site. Vos réponses partent par e-mail.';
    }
}
