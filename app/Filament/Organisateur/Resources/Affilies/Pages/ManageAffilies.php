<?php

namespace App\Filament\Organisateur\Resources\Affilies\Pages;

use App\Filament\Organisateur\Resources\Affilies\AffilieResource;
use App\Models\Affilie;
use App\Support\Ventes\Affiliation;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAffilies extends ManageRecords
{
    protected static string $resource = AffilieResource::class;

    public function getSubheading(): ?string
    {
        return 'Ils partagent leur lien et gagnent une part de chaque vente. Vous leur versez leurs gains vous-même.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter un affilié')->after(fn (Affilie $record) => Affiliation::inviter($record))];
    }
}
