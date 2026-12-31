<?php

namespace App\Filament\Organisateur\Resources\Conceptions;

use App\Enums\TypeConception;
use App\Filament\Organisateur\Resources\Affiches\AfficheResource;
use App\Filament\Organisateur\Resources\Conceptions\Pages\ManageConceptions;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Conception;
use App\Models\Paiement;
use App\Models\Tournoi;
use App\Support\Affiches\Conceptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Visuels demandés à l'équipe de la plateforme.
 */
class ConceptionResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Conception::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $navigationParentItem = 'Affiches';

    protected static ?string $modelLabel = 'conception';

    protected static ?string $navigationLabel = 'Conceptions sur demande';

    protected static ?int $navigationSort = 56;

    public static function canViewAny(): bool
    {
        return AfficheResource::canViewAny() && (Conceptions::types(Filament::getTenant()) !== [] || Conception::query()->exists());
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function actionDemander(): Action
    {
        return Action::make('demander')->label('Demander un visuel')->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => Conceptions::types(Filament::getTenant()) !== [])
            ->modalDescription(fn (): ?string => ($offertes = Conceptions::offertes()) ? 'Vous avez '.$offertes.' conception(s) offerte(s).' : null)
            ->schema([
                Select::make('tournoi_id')->label('Tournoi')->required()->native(false)->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all()),
                Select::make('type')->label('Visuel')->required()->native(false)->options(fn (): array => Conceptions::types(Filament::getTenant())),
                Textarea::make('consigne')->label('Ce que vous voulez')->helperText('Match, date, lieu, textes exacts, photos à utiliser.')->required()->minLength(10)->maxLength(2000)->rows(5),
                TextInput::make('impression')->label('À imprimer aussi ? (facultatif)')->placeholder('2 bâches de 3 m × 2 m')->maxLength(200)->helperText('L’impression n’est jamais comprise : nous vous donnons un prix, vous l’acceptez ou non.'),
            ])
            ->modalSubmitActionLabel('Envoyer')
            ->action(function (array $data, Action $action): void {
                try {
                    Conceptions::demander(Filament::getTenant(), Filament::auth()->user(), Tournoi::query()->findOrFail($data['tournoi_id']), TypeConception::from($data['type']), $data['consigne'], $data['impression'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Demande envoyée.')->send();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tournoi'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('type')->label('Visuel')->weight('bold')->wrap()->formatStateUsing(fn (TypeConception $state): string => $state->libelle())
                    ->description(fn (Conception $record): string => $record->tournoi->nom.' · '.$record->consigne),
                TextColumn::make('statut')->label('État')->badge()->formatStateUsing(fn (string $state): string => Conception::STATUTS[$state])
                    ->color(fn (string $state): string => ['livree' => 'success', 'refusee' => 'danger'][$state] ?? 'warning')->description(fn (Conception $record): ?string => $record->reponse),
                TextColumn::make('impression')->label('Impression')->wrap()->placeholder('-')->visibleFrom('md')->description(fn (Conception $record): ?string => match (true) {
                    ! $record->impression => null,
                    $record->impression_prix === null => 'Prix en attente',
                    default => Paiement::francs($record->impression_prix).($record->impression_acceptee_at ? ' · accepté' : ' · à accepter'),
                }),
            ])
            ->recordActions([
                Action::make('telecharger')->label('Télécharger')->icon(Heroicon::OutlinedArrowDownTray)->visible(fn (Conception $record): bool => $record->fichier !== null)
                    ->url(fn (Conception $record): string => route('conception', ['organisation' => Filament::getTenant()->slug, 'conception' => $record->id])),
                Action::make('accepter')->label('Accepter le prix')->icon(Heroicon::OutlinedPrinter)->color('success')
                    ->visible(fn (Conception $record): bool => $record->impression_prix !== null && $record->impression_acceptee_at === null)
                    ->requiresConfirmation()->modalDescription(fn (Conception $record): string => $record->impression.' : '.Paiement::francs((int) $record->impression_prix).', à payer en plus de votre forfait.')
                    ->action(function (Conception $record): void {
                        Conceptions::accepterLImpression($record, Filament::auth()->user(), (int) $record->impression_prix);
                        Notification::make()->success()->title('Prix accepté. Nous vous contactons pour le paiement.')->send();
                    }),
            ])
            ->emptyStateHeading('Aucune demande');
    }

    public static function getPages(): array
    {
        return ['index' => ManageConceptions::route('/')];
    }
}
