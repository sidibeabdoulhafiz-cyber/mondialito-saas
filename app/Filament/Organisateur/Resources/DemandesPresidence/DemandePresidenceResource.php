<?php

namespace App\Filament\Organisateur\Resources\DemandesPresidence;

use App\Enums\StatutDemandePresidence;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\DemandesPresidence\Pages\ListDemandesPresidence;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\DemandePresidence;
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
 * Demandes des comptes qui veulent devenir présidents d'équipe dans l'organisation.
 */
class DemandePresidenceResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = DemandePresidence::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Equipes;

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'demande de présidence';

    protected static ?string $pluralModelLabel = 'demandes de présidence';

    protected static ?string $navigationLabel = 'Présidents d’équipe';

    protected static ?string $slug = 'presidents';

    public static function getNavigationBadge(): ?string
    {
        $aExaminer = DemandePresidence::query()->where('statut', StatutDemandePresidence::EnAttente)->count();

        return $aExaminer > 0 ? (string) $aExaminer : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Demandeur')->weight('bold')->searchable()
                    ->description(fn (DemandePresidence $record): string => $record->telephone.' · '.$record->user->email),
                TextColumn::make('equipe')->label('Équipe')->placeholder('-')->wrap()->extraAttributes(['style' => 'min-width: 11rem'])
                    ->description(fn (DemandePresidence $record): ?string => $record->message),
                TextColumn::make('statut')->label('Demande')->badge(),
                TextColumn::make('created_at')->label('Reçue le')->date('d/m/Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('statut')->label('Demande')->options(StatutDemandePresidence::class)
                    ->default(StatutDemandePresidence::EnAttente->value),
            ])
            ->recordActions([
                Action::make('accepter')->label('Accepter')->icon(Heroicon::OutlinedCheckBadge)->button()
                    ->visible(fn (DemandePresidence $record): bool => $record->statut === StatutDemandePresidence::EnAttente
                        && auth()->user()->can('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription('Ce compte pourra inscrire des équipes aux tournois de l’organisation.')
                    ->action(fn (DemandePresidence $record) => static::traiter($record, fn () => $record->accepter(auth()->user()), 'est maintenant président d’équipe.')),
                Action::make('refuser')->label('Refuser')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (DemandePresidence $record): bool => $record->statut === StatutDemandePresidence::EnAttente
                        && auth()->user()->can('update', $record))
                    ->schema([
                        Textarea::make('reponse')->label('Réponse (montrée au demandeur)')->rows(3)->maxLength(300),
                    ])
                    ->action(fn (DemandePresidence $record, array $data) => static::traiter($record, fn () => $record->refuser(auth()->user(), $data['reponse'] ?? null), ': demande refusée.')),
            ])
            ->emptyStateHeading('Aucune demande')
            ->emptyStateDescription('Les présidents d’équipe font leur demande depuis l’espace équipe, avant d’inscrire leur équipe.');
    }

    private static function traiter(DemandePresidence $demande, callable $traitement, string $succes): void
    {
        abort_unless(auth()->user()->can('update', $demande), 403);

        try {
            $traitement();
        } catch (RegleTournoiEnfreinte $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($demande->user->name.' '.$succes)->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDemandesPresidence::route('/'),
        ];
    }
}
