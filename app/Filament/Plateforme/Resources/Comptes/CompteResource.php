<?php

namespace App\Filament\Plateforme\Resources\Comptes;

use App\Filament\Plateforme\Resources\Comptes\Pages\ManageComptes;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\User;
use App\Support\Comptes\DoubleAuthentification;
use App\Support\Comptes\ExportCompte;
use App\Support\Comptes\SuppressionCompte;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Comptes de la plateforme : suppression sur demande (repris de Mondialito Sports : UtilisateurResource,
 * action « Supprimer le compte »).
 */
class CompteResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'comptes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Organisateurs;

    protected static ?string $modelLabel = 'compte';

    protected static ?string $pluralModelLabel = 'comptes';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('organisations'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nom')->weight('semibold')->searchable(['name', 'email'])->description(fn (User $record): string => $record->email),
                TextColumn::make('organisations_count')->label('Organisations')->numeric()->visibleFrom('md'),
                IconColumn::make('double_authentification')->label('Double authentification')->boolean()->visibleFrom('md')
                    ->state(fn (User $record): bool => filled($record->getAppAuthenticationSecret())),
                TextColumn::make('created_at')->label('Inscrit le')->date('d/m/Y')->sortable()->visibleFrom('md'),
                TextColumn::make('supprime_at')->label('Supprimé le')->date('d/m/Y')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('actifs')->label('Comptes actifs')->default()->query(fn (Builder $query) => $query->whereNull('supprime_at')),
                Filter::make('supprimes')->label('Comptes supprimés')->query(fn (Builder $query) => $query->whereNotNull('supprime_at')),
            ])
            ->recordActions([ActionGroup::make([static::actionExporter(), static::actionReinitialiserDoubleAuthentification(), static::actionSupprimer()])]);
    }

    public static function actionExporter(): Action
    {
        return Action::make('exporter')->label('Exporter ses données')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
            ->visible(fn (User $record): bool => $record->supprime_at === null)
            ->requiresConfirmation()
            ->modalDescription('À faire à la demande de la personne, après avoir vérifié son identité. Le fichier contient ses données personnelles.')
            ->action(function (User $record): StreamedResponse {
                $donnees = ExportCompte::donnees($record, auth()->user());

                return response()->streamDownload(function () use ($donnees): void {
                    echo json_encode($donnees, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                }, 'donnees-compte-'.$record->id.'.json', ['Content-Type' => 'application/json']);
            });
    }

    public static function actionReinitialiserDoubleAuthentification(): Action
    {
        return Action::make('reinitialiserDoubleAuthentification')->label('Réinitialiser la double authentification')->icon(Heroicon::OutlinedKey)->color('gray')
            ->visible(fn (User $record): bool => filled($record->getAppAuthenticationSecret()) && ! $record->is(auth()->user()))
            ->requiresConfirmation()
            ->modalDescription('À faire seulement si la personne a perdu son téléphone et ses codes de secours, après avoir vérifié son identité. D’ici à ce qu’elle la réactive, son mot de passe suffira pour se connecter.')
            ->action(function (User $record): void {
                DoubleAuthentification::reinitialiser($record, auth()->user());
                Notification::make()->success()->title('Double authentification réinitialisée.')->send();
            });
    }

    public static function actionSupprimer(): Action
    {
        return Action::make('supprimerCompte')->label('Supprimer le compte')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn (User $record): bool => $record->supprime_at === null && ! $record->is(auth()->user()))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => 'Supprimer le compte de '.$record->name.' ?')
            ->modalDescription(function (User $record): string {
                $historique = SuppressionCompte::historique($record);

                return $historique === []
                    ? 'Ce compte n’a aucun historique : il sera supprimé définitivement.'
                    : 'Ce compte a un historique ('.collect($historique)->map(fn (int $nombre, string $libelle): string => $nombre.' '.$libelle)->implode(', ')
                        .'). Il sera anonymisé : nom, e-mail et mot de passe effacés, plus aucune connexion ; ces traces restent.';
            })
            ->modalSubmitActionLabel('Supprimer')
            ->action(function (User $record, Action $action): void {
                try {
                    $resultat = SuppressionCompte::supprimer($record, auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title($resultat === 'supprime' ? 'Compte supprimé.' : 'Compte anonymisé.')->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageComptes::route('/')];
    }
}
