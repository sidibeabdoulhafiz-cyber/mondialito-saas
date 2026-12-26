<?php

namespace App\Filament\Plateforme\Resources\Conceptions;

use App\Enums\TypeConception;
use App\Filament\Plateforme\Resources\Conceptions\Pages\ManageConceptions;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Conception;
use App\Models\Paiement;
use App\Models\Scopes\ScopeOrganisation;
use App\Support\Affiches\Conceptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Visuels demandés par les organisateurs : à livrer, à refuser, et le prix des impressions.
 */
class ConceptionResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Conception::class;

    protected static ?string $slug = 'conceptions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Affiches;

    protected static ?string $modelLabel = 'conception';

    protected static ?int $navigationSort = 31;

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
        $sansFiltre = fn ($query) => $query->withoutGlobalScope(ScopeOrganisation::class);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organisation.forfait', 'user', 'tournoi' => $sansFiltre]))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("case when statut = 'demandee' then 0 else 1 end")->orderBy('created_at'))
            ->columns([
                TextColumn::make('type')->label('Visuel')->weight('bold')->wrap()->formatStateUsing(fn (TypeConception $state): string => $state->libelle())->description(fn (Conception $record): string => $record->consigne),
                TextColumn::make('organisation.nom')->label('Organisation')->wrap()->searchable()->description(fn (Conception $record): string => ($record->organisation->forfait?->nom ?? 'Pilote').' · '.$record->tournoi?->nom),
                TextColumn::make('statut')->label('État')->badge()->formatStateUsing(fn (string $state): string => Conception::STATUTS[$state])
                    ->color(fn (string $state): string => ['livree' => 'success', 'refusee' => 'danger'][$state] ?? 'warning')->description(fn (Conception $record): string => $record->created_at->diffForHumans()),
                TextColumn::make('impression')->wrap()->placeholder('-')->visibleFrom('md')
                    ->description(fn (Conception $record): ?string => $record->impression_prix === null ? null : Paiement::francs($record->impression_prix).($record->impression_acceptee_at ? ' · accepté' : ' · proposé')),
            ])
            ->filters([SelectFilter::make('statut')->label('État')->options(Conception::STATUTS)])
            ->recordActions([
                Action::make('livrer')->label(fn (Conception $record): string => $record->fichier ? 'Remplacer le fichier' : 'Livrer')->icon(Heroicon::OutlinedArrowUpTray)->visible(fn (Conception $record): bool => $record->statut !== 'refusee')
                    ->schema([
                        FileUpload::make('fichier')->label('Fichier final')->required()->storeFiles(false)->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf', 'application/zip'])->maxSize(12288)->helperText('JPG, PNG, PDF ou ZIP, 12 Mo au plus.'),
                        Textarea::make('message')->label('Message (facultatif)')->maxLength(500)->rows(3),
                    ])
                    ->action(function (Conception $record, array $data): void {
                        Conceptions::livrer($record, auth()->user(), $data['fichier'], $data['message'] ?? null);
                        Notification::make()->success()->title('Visuel livré.')->send();
                    }),
                ActionGroup::make([
                    Action::make('telecharger')->label('Télécharger')->icon(Heroicon::OutlinedArrowDownTray)->visible(fn (Conception $record): bool => $record->fichier !== null)
                        ->url(fn (Conception $record): string => route('conception', ['organisation' => $record->organisation->slug, 'conception' => $record->id])),
                    Action::make('chiffrer')->label('Donner le prix de l’impression')->icon(Heroicon::OutlinedPrinter)->visible(fn (Conception $record): bool => $record->impression !== null && $record->impression_acceptee_at === null)
                        ->modalDescription(fn (Conception $record): ?string => $record->impression)
                        ->schema([TextInput::make('prix')->label('Prix (F CFA)')->numeric()->integer()->minValue(1)->maxValue(100000000)->required()])
                        ->action(function (Conception $record, array $data): void {
                            Conceptions::chiffrerLImpression($record, auth()->user(), (int) $data['prix']);
                            Notification::make()->success()->title('Prix envoyé.')->send();
                        }),
                    Action::make('refuser')->label('Refuser')->icon(Heroicon::OutlinedXCircle)->color('danger')->visible(fn (Conception $record): bool => $record->statut === 'demandee')
                        ->schema([Textarea::make('motif')->label('Motif, envoyé à l’organisateur')->required()->maxLength(500)->rows(3)])
                        ->action(function (Conception $record, array $data): void {
                            Conceptions::refuser($record, auth()->user(), $data['motif']);
                            Notification::make()->success()->title('Demande refusée.')->send();
                        }),
                ]),
            ])
            ->emptyStateHeading('Aucune demande');
    }

    public static function getNavigationBadge(): ?string
    {
        $nombre = static::getEloquentQuery()->where('statut', 'demandee')->count();

        return $nombre ? (string) $nombre : null;
    }

    public static function getPages(): array
    {
        return ['index' => ManageConceptions::route('/')];
    }
}
