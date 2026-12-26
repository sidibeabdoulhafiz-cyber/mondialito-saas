<?php

namespace App\Filament\Plateforme\Resources\CodesPromo\Pages;

use App\Filament\Plateforme\Resources\CodesPromo\CodePromoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCodesPromo extends ManageRecords
{
    protected static string $resource = CodePromoResource::class;

    public function getSubheading(): ?string
    {
        return 'Réductions, mois ou conceptions offerts. Notez l’apporteur pour suivre qui amène des organisateurs.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau code')];
    }
}
