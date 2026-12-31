<?php

namespace App\Filament\Plateforme\Resources\DemandesSupport;

use App\Filament\Plateforme\Resources\DemandesSupport\Pages\ManageDemandesSupport;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\DemandeSupport;
use App\Models\Scopes\ScopeOrganisation;
use App\Support\Organisations\Support;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Questions des organisateurs. Les urgentes d'abord, puis les plus anciennes sans réponse.
 */
class DemandeSupportResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = DemandeSupport::class;

    protected static ?string $slug = 'demandes-support';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Organisateurs;

    protected static ?string $modelLabel = 'question';

    protected static ?string $pluralModelLabel = 'support';

    protected static ?int $navigationSort = 30;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(ScopeOrganisation::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation.forfait', 'user']))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('case when repondue_at is null then 0 else 1 end')->orderByDesc('urgente')->orderBy('created_at'))
            ->columns([
                TextColumn::make('sujet')->weight('bold')->searchable()->wrap()->description(fn (DemandeSupport $record): string => $record->message),
                TextColumn::make('organisation.nom')->label('Organisation')->searchable()->wrap()
                    ->description(fn (DemandeSupport $record): string => ($record->organisation->forfait?->nom ?? 'Pilote').' · '.($record->user?->email ?? 'compte supprimé')),
                TextColumn::make('etat')->label('État')->badge()->state(fn (DemandeSupport $record): string => $record->repondue_at ? 'Répondue' : ($record->urgente ? 'Urgente' : 'En attente'))
                    ->color(fn (string $state): string => ['Répondue' => 'success', 'Urgente' => 'danger'][$state] ?? 'warning')
                    ->description(fn (DemandeSupport $record): string => $record->created_at->diffForHumans()),
            ])
            ->filters([TernaryFilter::make('repondue_at')->label('Répondue')->nullable()])
            ->recordActions([
                Action::make('repondre')->label(fn (DemandeSupport $record): string => $record->repondue_at ? 'Modifier la réponse' : 'Répondre')->icon(Heroicon::OutlinedPaperAirplane)
                    ->modalDescription(fn (DemandeSupport $record): string => $record->message)
                    ->fillForm(fn (DemandeSupport $record): array => ['reponse' => $record->reponse])
                    ->schema([Textarea::make('reponse')->label('Réponse, envoyée par e-mail')->required()->maxLength(5000)->rows(7)])
                    ->action(function (DemandeSupport $record, array $data): void {
                        Support::repondre($record, auth()->user(), $data['reponse']);
                        Notification::make()->success()->title('Réponse envoyée.')->send();
                    }),
            ])
            ->emptyStateHeading('Aucune question');
    }

    public static function getNavigationBadge(): ?string
    {
        $nombre = static::getEloquentQuery()->whereNull('repondue_at')->count();

        return $nombre ? (string) $nombre : null;
    }

    public static function getPages(): array
    {
        return ['index' => ManageDemandesSupport::route('/')];
    }
}
