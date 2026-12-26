<?php

namespace App\Filament\Organisateur\Resources\Conceptions\Pages;

use App\Filament\Organisateur\Resources\Conceptions\ConceptionResource;
use Filament\Resources\Pages\ManageRecords;

class ManageConceptions extends ManageRecords
{
    protected static string $resource = ConceptionResource::class;

    public function getSubheading(): ?string
    {
        return 'Visuels faits pour vous par notre équipe. Le fichier numérique est compris selon votre forfait ; l’impression se paie toujours à part.';
    }

    protected function getHeaderActions(): array
    {
        return [ConceptionResource::actionDemander()];
    }
}
