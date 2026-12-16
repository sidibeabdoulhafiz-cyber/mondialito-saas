<?php

namespace App\Filament\Organisateur\Resources\PagesLegales\Pages;

use App\Filament\Organisateur\Resources\PagesLegales\PageLegaleResource;
use App\Models\PageLegale;
use Filament\Resources\Pages\ManageRecords;

class ManagePagesLegales extends ManageRecords
{
    protected static string $resource = PageLegaleResource::class;

    public function mount(): void
    {
        PageLegale::assurer();   // les trois pages existent toujours, avec le texte par défaut au départ

        parent::mount();
    }

    public function getSubheading(): ?string
    {
        return 'Publiées sur votre espace public. Adaptez le texte par défaut à votre organisation.';
    }
}
