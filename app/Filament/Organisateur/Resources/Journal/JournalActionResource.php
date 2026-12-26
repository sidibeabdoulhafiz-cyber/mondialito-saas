<?php

namespace App\Filament\Organisateur\Resources\Journal;

use App\Filament\Organisateur\Resources\Journal\Pages\ListJournal;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Support\Organisations\Staff;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Journal des actions sensibles de l'organisation, en lecture seule, pour ses administrateurs.
 */
class JournalActionResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = JournalAction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $modelLabel = 'action';

    protected static ?string $pluralModelLabel = 'journal des actions';

    protected static ?string $navigationLabel = 'Journal des actions';

    protected static ?string $slug = 'journal';

    protected static ?int $navigationSort = 95;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && Staff::peutGerer(auth()->user(), $organisation);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'cible']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i'),
                TextColumn::make('action')->badge()->color('gray')->formatStateUsing(fn (string $state): string => JournalAction::ACTIONS[$state] ?? $state),
                TextColumn::make('details')->label('Détails')->wrap()->searchable()
                    ->description(fn (JournalAction $record): ?string => $record->cible?->name),
                TextColumn::make('user.name')->label('Par')->placeholder('Automatique ou compte supprimé'),
            ])
            ->filters([SelectFilter::make('action')->options(JournalAction::ACTIONS)])
            ->emptyStateHeading('Aucune action')
            ->emptyStateDescription('Les résultats modifiés, joueurs retirés, rôles changés et décisions s’inscrivent ici.');
    }

    public static function getPages(): array
    {
        return ['index' => ListJournal::route('/')];
    }
}
