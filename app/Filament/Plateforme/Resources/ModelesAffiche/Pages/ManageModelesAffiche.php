<?php

namespace App\Filament\Plateforme\Resources\ModelesAffiche\Pages;

use App\Filament\Plateforme\Resources\ModelesAffiche\ModeleAfficheResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageModelesAffiche extends ManageRecords
{
    protected static string $resource = ModeleAfficheResource::class;

    public function getSubheading(): ?string
    {
        return 'Catalogue proposé aux organisateurs. Chaque modèle prend leur logo et leurs couleurs.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter un modèle')];
    }
}
