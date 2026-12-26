<?php

namespace App\Filament\Organisateur\Resources\EditionsPassees\Pages;

use App\Filament\Organisateur\Resources\EditionsPassees\EditionPasseeResource;
use App\Support\Tournois\EditionsPassees;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;

class GererEditionPassee extends ViewRecord
{
    protected static string $resource = EditionPasseeResource::class;

    public function getSubheading(): ?string
    {
        $manque = (int) EditionsPassees::butsAAttribuer($this->getRecord())->sum('manque');

        return ($this->getRecord()->statut->value === 'brouillon' ? 'En saisie : invisible sur le site.' : 'Publiée sur le site.')
            .($manque ? ' '.$manque.' but(s) sans buteur.' : '');
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('Ajoutez les matchs avec « Saisie rapide », puis les buteurs de chaque match. Publiez quand tout est saisi.'),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditionPasseeResource::actionSaisieRapide(),
            EditionPasseeResource::actionImporterFiche(),
            EditionPasseeResource::actionsTelecharger(),
            EditionPasseeResource::actionPublier(),
            EditionPasseeResource::actionSupprimer(),
        ];
    }
}
