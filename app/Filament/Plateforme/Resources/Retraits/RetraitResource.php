<?php

namespace App\Filament\Plateforme\Resources\Retraits;

use App\Filament\Plateforme\Resources\Retraits\Pages\ManageRetraits;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Paiement;
use App\Models\Retrait;
use App\Models\Scopes\ScopeOrganisation;
use App\Support\Ventes\Portefeuille;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Retraits demandés par les organisateurs.
 */
class RetraitResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Retrait::class;

    protected static ?string $slug = 'retraits';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Facturation;

    protected static ?string $modelLabel = 'retrait';

    protected static ?int $navigationSort = 25;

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
            ->modifyQueryUsing(fn (Builder $query) => $query->with('organisation'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("case when statut = 'demande' then 0 else 1 end")->orderByDesc('id'))
            ->columns([
                TextColumn::make('organisation.nom')->label('Organisation')->weight('bold')->wrap()->searchable()->description(fn (Retrait $record): string => $record->reference.' · '.$record->created_at->format('d/m/Y H:i')),
                TextColumn::make('montant')->formatStateUsing(fn (int $state): string => Paiement::francs($state))->description(fn (Retrait $record): ?string => $record->est_test ? 'Test, aucun argent réel' : null),
                TextColumn::make('numero')->label('Vers')->copyable()->description(fn (Retrait $record): string => Retrait::OPERATEURS[$record->operateur].' · '.$record->titulaire),
                TextColumn::make('statut')->label('État')->badge()->formatStateUsing(fn (string $state): string => Retrait::STATUTS[$state])
                    ->color(fn (string $state): string => ['verse' => 'success', 'refuse' => 'danger'][$state] ?? 'warning')->description(fn (Retrait $record): ?string => $record->motif)->wrap(),
            ])
            ->filters([SelectFilter::make('statut')->label('État')->options(Retrait::STATUTS)])
            ->recordActions([
                Action::make('verser')->label('Noter versé')->icon(Heroicon::OutlinedCheckCircle)->color('success')->visible(fn (Retrait $record): bool => $record->statut === 'demande')
                    ->requiresConfirmation()->modalDescription(fn (Retrait $record): string => $record->est_test ? 'Retrait de test : n’envoyez aucun argent.' : 'À confirmer une fois l’argent envoyé.')
                    ->action(function (Retrait $record): void {
                        Portefeuille::traiter($record, auth()->user(), true);
                        Notification::make()->success()->title('Retrait versé.')->send();
                    }),
                Action::make('refuser')->label('Refuser')->icon(Heroicon::OutlinedXCircle)->color('danger')->visible(fn (Retrait $record): bool => $record->statut === 'demande')
                    ->schema([Textarea::make('motif')->label('Motif, envoyé à l’organisateur')->required()->maxLength(400)->rows(3)])
                    ->action(function (Retrait $record, array $data): void {
                        Portefeuille::traiter($record, auth()->user(), false, $data['motif']);
                        Notification::make()->success()->title('Retrait refusé.')->send();
                    }),
            ])
            ->emptyStateHeading('Aucun retrait');
    }

    public static function getNavigationBadge(): ?string
    {
        $nombre = static::getEloquentQuery()->where('statut', 'demande')->count();

        return $nombre ? (string) $nombre : null;
    }

    public static function getPages(): array
    {
        return ['index' => ManageRetraits::route('/')];
    }
}
