<?php

namespace App\Filament\Plateforme\Resources\Organisations\RelationManagers;

use App\Models\JournalAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class JournalRelationManager extends ListeDeLOrganisation
{
    protected static string $relationship = 'journal';

    protected static ?string $title = 'Historique';

    public function table(Table $table): Table
    {
        return $this->liste($table, fn (Builder $query) => $query->with(['user', 'cible']))
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i'),
                TextColumn::make('action')->badge()->color('gray')->formatStateUsing(fn (string $state): string => JournalAction::ACTIONS[$state] ?? $state),
                TextColumn::make('details')->label('Détails')->wrap()->searchable()->description(fn (JournalAction $record): ?string => $record->cible?->name),
                TextColumn::make('user.name')->label('Par')->placeholder('Automatique ou compte supprimé'),
            ])
            ->filters([SelectFilter::make('action')->options(JournalAction::ACTIONS)])
            ->emptyStateHeading('Aucune action');
    }
}
