<?php

namespace App\Filament\Plateforme\Resources\Organisations\RelationManagers;

use App\Enums\StatutTournoi;
use App\Models\Tournoi;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class TournoisRelationManager extends ListeDeLOrganisation
{
    protected static string $relationship = 'tournois';

    protected static ?string $title = 'Tournois';

    public function table(Table $table): Table
    {
        return $this->liste($table, fn (Builder $query) => $query->select('tournois.*')->selectSub(DB::table('equipes')->selectRaw('count(*)')->whereColumn('equipes.tournoi_id', 'tournois.id'), 'nombre_equipes'))
            ->columns([
                TextColumn::make('nom')->weight('bold')->searchable()->wrap()->description(fn (Tournoi $record): ?string => $record->lieu),
                TextColumn::make('statut')->badge(),
                TextColumn::make('nombre_equipes')->label('Équipes')->numeric()->alignEnd(),
                TextColumn::make('date_debut')->label('Début')->date('d/m/Y')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('voir')->label('Voir la page')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->iconButton()->color('gray')
                    ->visible(fn (Tournoi $record): bool => $record->statut !== StatutTournoi::Brouillon && $this->getOwnerRecord()->statut->estVisibleDuPublic())
                    ->url(fn (Tournoi $record): string => route('organisation.tournoi', ['organisation' => $this->getOwnerRecord()->slug, 'tournoi' => $record->slug]), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('Aucun tournoi');
    }
}
