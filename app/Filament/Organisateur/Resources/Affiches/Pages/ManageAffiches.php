<?php

namespace App\Filament\Organisateur\Resources\Affiches\Pages;

use App\Filament\Organisateur\Resources\Affiches\AfficheResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageAffiches extends ManageRecords
{
    protected static string $resource = AfficheResource::class;

    public function getSubheading(): ?string
    {
        return 'Votre logo, vos couleurs et vos matchs se placent tout seuls.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('modeles')->label('Voir les modèles')->icon(Heroicon::OutlinedSwatch)->color('gray')->url(AfficheResource::getUrl('modeles')),
            AfficheResource::actionCreer(),
        ];
    }
}
