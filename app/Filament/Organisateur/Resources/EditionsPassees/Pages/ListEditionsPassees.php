<?php

namespace App\Filament\Organisateur\Resources\EditionsPassees\Pages;

use App\Filament\Organisateur\Resources\EditionsPassees\EditionPasseeResource;
use App\Support\Tournois\EditionsPassees;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;

class ListEditionsPassees extends ListRecords
{
    protected static string $resource = EditionPasseeResource::class;

    public function getSubheading(): ?string
    {
        return 'Les tournois joués avant la plateforme : saisissez les matchs et les buteurs, puis publiez.';
    }

    protected function getHeaderActions(): array
    {
        return [
            EditionPasseeResource::actionImporterFiche(),
            EditionPasseeResource::actionsTelecharger(),
            Action::make('nouveau')->label('Ajouter une édition')->icon(Heroicon::OutlinedPlus)
                ->schema([
                    Grid::make(3)->schema([
                        TextInput::make('numero_edition')->label('Édition n°')->numeric()->minValue(1)->maxValue(200),
                        TextInput::make('nom')->label('Nom du tournoi')->required()->maxLength(255)->columnSpan(2),
                    ]),
                    Grid::make(2)->schema([
                        DatePicker::make('date_debut')->label('Début')->required()->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('date_fin')->label('Fin')->required()->native(false)->displayFormat('d/m/Y')->afterOrEqual('date_debut'),
                    ]),
                    TextInput::make('lieu')->maxLength(255),
                    Select::make('format')->label('Format')->required()->default('poules')->native(false)
                        ->options(['poules' => 'Poules puis phase finale', 'elimination' => 'Élimination directe (sans poules)']),
                ])
                ->action(fn (array $data) => $this->redirect(GererEditionPassee::getUrl(['record' => EditionsPassees::creer($data)]))),
        ];
    }
}
