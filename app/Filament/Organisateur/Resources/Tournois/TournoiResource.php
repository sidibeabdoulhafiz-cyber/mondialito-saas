<?php

namespace App\Filament\Organisateur\Resources\Tournois;

use App\Enums\Fonction;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Tournois\Pages\CreateTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\EditTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\ListTournois;
use App\Filament\Organisateur\Resources\Tournois\Pages\PhaseFinaleDuTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\PoulesDuTournoi;
use App\Filament\Organisateur\Resources\Tournois\Schemas\TournoiForm;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Tournoi;
use App\Support\Comptes\DoubleAuthentification;
use App\Support\Tournois\RappelTirage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use UnitEnum;

class TournoiResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Tournoi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Tournois;

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'tournoi';

    protected static ?string $pluralModelLabel = 'tournois';

    protected static ?string $recordTitleAttribute = 'nom';

    /**
     * Les éditions passées ont leur propre écran.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('est_archive', false);
    }

    public static function form(Schema $schema): Schema
    {
        return TournoiForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('nom')->label('Tournoi')->searchable()->weight('bold')
                    ->description(fn (Tournoi $record): string => $record->format->getLabel()),
                TextColumn::make('statut')->label('Statut')->badge(),
                TextColumn::make('date_debut')->label('Début')->date('d/m/Y')->sortable()->toggleable(),
                TextColumn::make('max_equipes')->label('Équipes')->numeric()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('statut')->label('Statut')->options(StatutTournoi::class),
            ])
            ->recordActions([
                EditAction::make()->label('Modifier'),
                Action::make('poules')->label('Poules')->icon(Heroicon::OutlinedSquares2x2)
                    ->visible(fn (Tournoi $record): bool => PoulesDuTournoi::canAccess(['record' => $record]))
                    ->url(fn (Tournoi $record): string => PoulesDuTournoi::getUrl(['record' => $record])),
                ActionGroup::make([
                    Action::make('tv')->label('Mode TV')->icon(Heroicon::OutlinedTv)
                        ->visible(fn (Tournoi $record): bool => $record->statut->estPublic() && $record->organisation->aLaFonction(Fonction::GrandsOrganisateurs))
                        ->url(fn (Tournoi $record): string => route('organisation.tournoi.tv', ['organisation' => $record->organisation->slug, 'tournoi' => $record->slug]), shouldOpenInNewTab: true),
                    Action::make('phaseFinale')->label('Phase finale')->icon(Heroicon::OutlinedTrophy)
                        ->visible(fn (Tournoi $record): bool => PhaseFinaleDuTournoi::canAccess(['record' => $record]) && $record->statut !== StatutTournoi::Brouillon)
                        ->url(fn (Tournoi $record): string => PhaseFinaleDuTournoi::getUrl(['record' => $record])),
                    ...static::actionsDeStatut(),
                ]),
            ])
            ->emptyStateHeading('Aucun tournoi')
            ->emptyStateDescription('Créez un tournoi : il reste en brouillon, invisible du public, jusqu\'à l\'ouverture des inscriptions.');
    }

    /**
     * @return list<Action>
     */
    /**
     * « Envoyer le rappel du tirage » (repris de Mondialito Sports), tant que le tirage est à venir.
     */
    public static function actionRappelTirage(): Action
    {
        return Action::make('rappelTirage')
            ->label('Envoyer le rappel du tirage')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->visible(fn (Tournoi $record): bool => $record->tirageAVenir() && $record->organisation->aLaFonction(Fonction::Notifications))
            ->requiresConfirmation()
            ->modalHeading('Envoyer le rappel du tirage au sort')
            ->modalDescription('Un e-mail part tout de suite à chaque président d’équipe inscrite, avec la date, l’heure et le lieu du tirage.')
            ->modalSubmitActionLabel('Envoyer')
            ->action(function (Tournoi $record): void {
                $resultat = RappelTirage::envoyer($record->fresh());
                Notification::make()->{$resultat['envoyes'] ? 'success' : 'warning'}()
                    ->title($resultat['envoyes'] ? 'Rappel envoyé à '.$resultat['envoyes'].' président(s).' : 'Aucun président à prévenir pour ce tournoi.')->send();
            });
    }

    public static function actionsDeStatut(): array
    {
        return [
            static::actionDeStatut('ouvrir', 'Ouvrir les inscriptions', StatutTournoi::Ouvert, Heroicon::OutlinedLockOpen,
                'Le tournoi devient visible du public et son format ne pourra plus changer.'),
            static::actionDeStatut('demarrer', 'Démarrer le tournoi', StatutTournoi::EnCours, Heroicon::OutlinedPlay),
            static::actionDeStatut('terminer', 'Terminer le tournoi', StatutTournoi::Termine, Heroicon::OutlinedFlag,
                'Résultats et classements restent consultables.'),
            static::actionDeStatut('annuler', 'Annuler le tournoi', StatutTournoi::Annule, Heroicon::OutlinedXCircle,
                'Le tournoi disparaît du site. Ses données sont conservées. Cette action est définitive.')
                ->color('danger'),
            DeleteAction::make()->label('Supprimer le brouillon'),
        ];
    }

    private static function actionDeStatut(string $nom, string $libelle, StatutTournoi $statut, Heroicon $icone, ?string $avertissement = null): Action
    {
        return Action::make($nom)
            ->label($libelle)
            ->icon($icone)
            ->visible(fn (Tournoi $record): bool => $record->statut->peutPasserA($statut)
                && auth()->user()->can('changerStatut', $record))
            ->requiresConfirmation($avertissement !== null)
            ->modalDescription($avertissement)
            ->action(function (Tournoi $record, Component $livewire) use ($statut): void {
                // Le tournoi devient public : le code de connexion protège d'abord le compte.
                if (! in_array($statut, [StatutTournoi::Brouillon, StatutTournoi::Annule], true) && DoubleAuthentification::estDue(auth()->user())) {
                    redirect()->setIntendedUrl(static::getUrl('edit', ['record' => $record]));
                    Notification::make()->warning()->title('Une étape avant l’ouverture : protégez votre compte avec un code.')
                        ->body('Vous reviendrez ensuite au tournoi pour l’ouvrir.')->seconds(10)->send();
                    $livewire->redirect(Filament::getCurrentPanel()->getSetUpRequiredMultiFactorAuthenticationUrl());

                    return;
                }

                try {
                    $record->changerStatut($statut);
                } catch (RegleTournoiEnfreinte $exception) {
                    Notification::make()->danger()
                        ->title($exception->getMessage())
                        ->body(implode("\n", $exception->raisons))
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()->success()->title($record->nom.' : '.mb_strtolower($statut->getLabel()))->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTournois::route('/'),
            'create' => CreateTournoi::route('/creer'),
            'edit' => EditTournoi::route('/{record}/modifier'),
            'poules' => PoulesDuTournoi::route('/{record}/poules'),
            'phase-finale' => PhaseFinaleDuTournoi::route('/{record}/phase-finale'),
        ];
    }
}
