<?php

namespace App\Filament\Plateforme\Resources\Factures;

use App\Filament\Plateforme\Resources\Factures\Pages\ManageFactures;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Facture;
use App\Models\Paiement;
use App\Models\Scopes\ScopeOrganisation;
use App\Support\Facturation\Facturation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Factures des organisateurs : la plateforme retrouve l'argent sur son compte, puis confirme.
 */
class FactureResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Facture::class;

    protected static ?string $slug = 'factures';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Facturation;

    protected static ?string $modelLabel = 'facture';

    protected static ?string $pluralModelLabel = 'factures';

    protected static ?int $navigationSort = 20;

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
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("case when statut = 'a_payer' then 0 else 1 end")->orderByDesc('id'))
            ->columns([
                TextColumn::make('numero')->label('Facture')->weight('bold')->searchable()->description(fn (Facture $record): string => $record->mois->translatedFormat('F Y')),
                TextColumn::make('organisation.nom')->label('Organisation')->searchable()->wrap(),
                TextColumn::make('total')->formatStateUsing(fn (int $state): string => Paiement::francs($state))->alignEnd(),
                TextColumn::make('statut')->badge()->formatStateUsing(fn (Facture $record): string => $record->libelleStatut())->color(fn (Facture $record): string => $record->couleurStatut())
                    ->description(fn (Facture $record): ?string => match (true) {
                        $record->transaction_declaree !== null && $record->statut === 'a_payer' => 'Transaction '.$record->transaction_declaree,
                        $record->statut === 'a_payer' => 'Échéance le '.$record->echeance->format('d/m/Y'),
                        default => $record->moyen ?? $record->motif_annulation,
                    }),
            ])
            ->filters([SelectFilter::make('statut')->options(Facture::STATUTS)])
            ->recordActions([
                Action::make('confirmer')->label('Noter payée')->icon(Heroicon::OutlinedCheckBadge)->button()
                    ->visible(fn (Facture $record): bool => $record->statut === 'a_payer')
                    ->fillForm(fn (Facture $record): array => ['moyen' => $record->transaction_declaree ? 'Wave · '.$record->transaction_declaree : null])
                    ->modalDescription(fn (Facture $record): string => 'Vérifiez d’abord que '.Paiement::francs($record->total).' sont arrivés sur le compte de la plateforme.')
                    ->schema([TextInput::make('moyen')->label('Moyen et numéro de transaction')->required()->maxLength(60)])
                    ->action(fn (Facture $record, array $data) => self::appliquer(fn () => Facturation::confirmer($record, auth()->user(), $data['moyen']), 'Facture payée.')),
                ActionGroup::make([
                    Action::make('voir')->label('Ouvrir la facture')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->url(fn (Facture $record): string => route('facture', $record->ulid), shouldOpenInNewTab: true),
                    Action::make('introuvable')->label('Paiement introuvable')->icon(Heroicon::OutlinedExclamationTriangle)->color('warning')
                        ->visible(fn (Facture $record): bool => $record->statut === 'a_payer' && $record->declaree_at !== null)->requiresConfirmation()
                        ->modalDescription('L’organisateur est prévenu et la facture redevient à payer.')
                        ->action(fn (Facture $record) => self::appliquer(fn () => Facturation::rejeterLaDeclaration($record, auth()->user()), 'Organisateur prévenu.')),
                    Action::make('annuler')->label('Annuler la facture')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (Facture $record): bool => $record->statut === 'a_payer')
                        ->schema([Textarea::make('motif')->label('Motif')->required()->maxLength(255)->helperText('Ce qu’elle contient ne sera pas refacturé.')])
                        ->action(fn (Facture $record, array $data) => self::appliquer(fn () => Facturation::annuler($record, auth()->user(), $data['motif']), 'Facture annulée.')),
                ]),
            ])
            ->emptyStateHeading('Aucune facture')
            ->emptyStateDescription(Facturation::estActive() ? 'Elles sont créées au début de chaque mois.' : 'La facturation est éteinte (FACTURATION_ACTIVE).');
    }

    private static function appliquer(callable $traitement, string $succes): void
    {
        try {
            $traitement();
            Notification::make()->success()->title($succes)->send();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
        }
    }

    public static function getNavigationBadge(): ?string
    {
        $nombre = static::getEloquentQuery()->where('statut', 'a_payer')->whereNotNull('declaree_at')->count();

        return $nombre ? (string) $nombre : null;
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Paiements déclarés, à confirmer';
    }

    public static function getPages(): array
    {
        return ['index' => ManageFactures::route('/')];
    }
}
