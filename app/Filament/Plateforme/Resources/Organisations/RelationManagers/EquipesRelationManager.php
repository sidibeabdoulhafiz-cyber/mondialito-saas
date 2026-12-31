<?php

namespace App\Filament\Plateforme\Resources\Organisations\RelationManagers;

use App\Models\Equipe;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EquipesRelationManager extends ListeDeLOrganisation
{
    protected static string $relationship = 'equipes';

    protected static ?string $title = 'Équipes';

    public function table(Table $table): Table
    {
        return $this->liste($table, fn (Builder $query) => $query->with(['tournoi' => self::sansFiltre(), 'president']))
            ->columns([
                TextColumn::make('nom')->weight('bold')->searchable()->wrap()->description(fn (Equipe $record): ?string => $record->ville),
                TextColumn::make('tournoi.nom')->label('Tournoi')->wrap(),
                TextColumn::make('president.name')->label('Président')->placeholder('—')->description(fn (Equipe $record): ?string => $record->telephone),
                TextColumn::make('statut')->badge(),
            ])
            ->emptyStateHeading('Aucune équipe');
    }
}
