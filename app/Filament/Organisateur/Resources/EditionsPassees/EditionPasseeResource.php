<?php

namespace App\Filament\Organisateur\Resources\EditionsPassees;

use App\Filament\Organisateur\Resources\EditionsPassees\Pages\GererEditionPassee;
use App\Filament\Organisateur\Resources\EditionsPassees\Pages\ListEditionsPassees;
use App\Filament\Organisateur\Resources\EditionsPassees\RelationManagers\MatchsRelationManager;
use App\Models\Tournoi;
use App\Support\Tournois\EditionsPassees;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Éditions passées (reprises de Mondialito Sports : TournoisPasses) : tournois joués avant la plateforme, saisis
 * après coup puis publiés avec leur palmarès. Aucune alerte, aucun e-mail.
 */
class EditionPasseeResource extends Resource
{
    protected static ?string $model = Tournoi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?string $modelLabel = 'édition passée';

    protected static ?string $pluralModelLabel = 'éditions passées';

    protected static ?string $slug = 'editions-passees';

    protected static ?string $recordTitleAttribute = 'nom';

    protected static ?int $navigationSort = 12;

    public static function canViewAny(): bool
    {
        return Filament::getTenant()?->roleDe(auth()->user())?->peutAdministrer() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('est_archive', true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('rencontres'))
            ->defaultSort('date_debut', 'desc')
            ->columns([
                TextColumn::make('nom')->weight('bold')->searchable()
                    ->description(fn (Tournoi $record): ?string => $record->numero_edition ? $record->numero_edition.'e édition' : null),
                TextColumn::make('date_debut')->label('Dates')->date('d/m/Y')->visibleFrom('md'),
                TextColumn::make('rencontres_count')->label('Matchs')->alignCenter(),
                TextColumn::make('statut')->badge()
                    ->formatStateUsing(fn (Tournoi $record): string => $record->est_archive && $record->statut->value === 'brouillon' ? 'En saisie' : 'Publiée'),
            ])
            ->recordUrl(fn (Tournoi $record): string => GererEditionPassee::getUrl(['record' => $record]))
            ->emptyStateHeading('Aucune édition passée')
            ->emptyStateDescription('Ajoutez une édition jouée avant la plateforme : ses matchs, ses buteurs, puis publiez-la avec son palmarès.');
    }

    public static function actionSaisieRapide(): Action
    {
        return Action::make('saisieRapide')->label('Saisie rapide (texte)')->icon(Heroicon::OutlinedBolt)->color('gray')
            ->modalDescription('Une ligne par match, sous le titre de sa phase. Les équipes inconnues sont créées ; ressaisir un match le met à jour.')
            ->schema([
                Textarea::make('texte')->label('Matchs')->required()->rows(14)->extraInputAttributes(['class' => 'font-mono'])
                    ->placeholder("[Poule A]\nLions 2-1 Aigles | 12/05/2025 16:00\nÉléphants vs Panthères\n[Demi-finales]\nLions 1-1 Éléphants (4-3 tab)\n[Finale]\nLions 2-0 Panthères"),
            ])
            ->action(function (array $data, Tournoi $record): void {
                $rapport = EditionsPassees::importer($record, $data['texte']);
                $notification = Notification::make()->title($rapport['matchs'].' match(s) enregistré(s), '.$rapport['equipes'].' équipe(s) créée(s).');

                if ($rapport['erreurs']) {
                    $notification->warning()->persistent()->body(collect($rapport['erreurs'])->map(fn (string $erreur, int $ligne): string => 'Ligne '.$ligne.' : '.$erreur)->implode("\n"));
                } else {
                    $notification->success();
                }

                $notification->send();
            });
    }

    public static function actionPublier(): Action
    {
        $manque = fn (Tournoi $record): int => (int) EditionsPassees::butsAAttribuer($record)->sum('manque');

        return Action::make('publier')
            ->label(fn (Tournoi $record): string => $record->statut->value === 'brouillon' ? 'Publier cette édition' : 'Déjà publiée : recalculer')
            ->icon(Heroicon::OutlinedGlobeAlt)->color('success')
            ->disabled(fn (Tournoi $record): bool => ! $record->rencontres()->exists())
            ->requiresConfirmation()
            ->modalDescription('L’édition devient visible sur le site comme un tournoi terminé : poules, classements, tableau final, matchs, buteurs. Elle entre dans l’historique et le palmarès (champion, finaliste, 3e, meilleur buteur). Aucune alerte et aucun e-mail ne sont envoyés.')
            ->schema(fn (Tournoi $record): array => ($n = $manque($record)) ? [
                Radio::make('buteurs')->label($n.' but(s) n’ont pas encore de buteur. Que faire ?')->required()->default('inconnu')
                    ->options([
                        'inconnu' => 'Les attribuer au « Joueur 1 » de chaque équipe (buteur inconnu, jamais classé)',
                        'laisser' => 'Publier tel quel : buteurs à compléter plus tard',
                    ]),
            ] : [])
            ->action(function (array $data, Tournoi $record, Action $action): void {
                try {
                    EditionsPassees::publier($record, auth()->user(), $data['buteurs'] ?? 'exiger');
                } catch (InvalidArgumentException $erreur) {
                    Notification::make()->danger()->title('Publication impossible')->body($erreur->getMessage())->persistent()->send();
                    $action->cancel();
                }

                Notification::make()->success()->title('Édition publiée.')->body('Elle est sur le site, avec son palmarès (champion, finaliste, 3e, meilleur buteur) tiré des résultats.')->send();
            });
    }

    public static function actionSupprimer(): Action
    {
        return Action::make('supprimerEdition')->label('Supprimer cette édition')->icon(Heroicon::OutlinedTrash)->color('danger')->outlined()
            ->modalDescription('L’édition, ses équipes, ses matchs, ses buteurs et son palmarès sont supprimés définitivement.')
            ->schema([TextInput::make('confirmation')->label('Tapez SUPPRIMER pour confirmer')->required()->in(['SUPPRIMER'])
                ->validationMessages(['in' => 'Tapez SUPPRIMER en majuscules.'])])
            ->action(function (Tournoi $record): void {
                EditionsPassees::supprimer($record, auth()->user());
                Notification::make()->success()->title('Édition supprimée.')->send();
            })
            ->successRedirectUrl(fn (): string => ListEditionsPassees::getUrl());
    }

    public static function getRelations(): array
    {
        return [MatchsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEditionsPassees::route('/'),
            'gerer' => GererEditionPassee::route('/{record}'),
        ];
    }
}
