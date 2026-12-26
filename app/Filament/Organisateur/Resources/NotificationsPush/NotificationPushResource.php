<?php

namespace App\Filament\Organisateur\Resources\NotificationsPush;

use App\Enums\Fonction;
use App\Filament\Organisateur\Resources\NotificationsPush\Pages\ManageNotificationsPush;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\AbonnementPush;
use App\Models\NotificationPush;
use App\Models\Tournoi;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Alertes Web Push de l'organisation (repris de Mondialito Sports) : historique et envoi manuel.
 */
class NotificationPushResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = NotificationPush::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $modelLabel = 'alerte';

    protected static ?string $navigationLabel = 'Alertes';

    protected static ?string $slug = 'alertes';

    protected static ?int $navigationSort = 62;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return ($organisation?->roleDe(auth()->user())?->peutAdministrer() ?? false) && $organisation->aLaFonction(Fonction::Notifications);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    public static function optionsTournois(): array
    {
        return Tournoi::query()->publics()->orderByDesc('date_debut')->pluck('nom', 'id')->all();
    }

    public static function abonnes(): int
    {
        return AbonnementPush::query()->count();
    }

    public static function table(Table $table): Table
    {
        $couleurs = ['en_attente' => 'gray', 'envoyee' => 'success', 'partielle' => 'warning', 'echec' => 'danger', 'sans_destinataire' => 'gray'];

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('cibleTournoi'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('titre')->weight('bold')->wrap()->description(fn (NotificationPush $record): string => $record->corps),
                TextColumn::make('declencheur')->label('Origine')->badge()->color('gray')->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => NotificationPush::DECLENCHEURS[$state] ?? $state),
                TextColumn::make('cible')->label('Destinataires')->state(fn (NotificationPush $record): string => $record->libelleCible())->visibleFrom('lg'),
                TextColumn::make('statut')->badge()->color(fn (string $state): string => $couleurs[$state] ?? 'gray')
                    ->formatStateUsing(fn (string $state, NotificationPush $record): string => (NotificationPush::STATUTS[$state] ?? $state).($record->envoyee_at ? ' · '.$record->nb_succes.'/'.$record->nb_cibles : '')),
                TextColumn::make('created_at')->label('Le')->dateTime('d/m H:i')->visibleFrom('md'),
            ])
            ->emptyStateHeading('Aucune alerte')
            ->emptyStateDescription('Les alertes partent toutes seules (articles, coups d’envoi, buts, scores finals, inscriptions) aux personnes abonnées sur votre site. Vous pouvez aussi en envoyer une.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageNotificationsPush::route('/')];
    }
}
