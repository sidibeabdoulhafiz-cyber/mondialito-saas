<?php

namespace App\Filament\Organisateur\Resources\Partenaires\Pages;

use App\Filament\Organisateur\Resources\Partenaires\PartenaireResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePartenaires extends ManageRecords
{
    protected static string $resource = PartenaireResource::class;

    public function getSubheading(): ?string
    {
        return 'Leurs logos se placent sur vos affiches.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter un partenaire')];
    }
}
