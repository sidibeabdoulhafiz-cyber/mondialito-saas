<?php

namespace App\Filament\Organisateur\Resources\EditionsPassees;

use App\Filament\Organisateur\Resources\EditionsPassees\Pages\GererEditionPassee;
use App\Filament\Organisateur\Resources\EditionsPassees\Pages\ListEditionsPassees;
use App\Filament\Organisateur\Resources\EditionsPassees\RelationManagers\MatchsRelationManager;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Tournoi;
use App\Support\Tournois\EditionsPassees;
use App\Support\Tournois\FicheTournoi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Éditions passées (reprises de Mondialito Sports : TournoisPasses) : tournois joués avant la plateforme, saisis
 * après coup puis publiés avec leur palmarès. Aucune alerte, aucun e-mail.
 */
class EditionPasseeResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Tournoi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Tournois;

    protected static ?string $navigationParentItem = 'Tournois';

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

    /**
     * Importer une fiche tournoi entière (reprise de Mondialito Sports) : dans l'édition ouverte, sinon dans une nouvelle.
     */
    public static function actionImporterFiche(): Action
    {
        $analyse = fn (Get $get): ?array => filled($get('fiche')) ? FicheTournoi::analyser((string) $get('fiche')) : null;
        $doublon = fn (Get $get, ?Tournoi $record): ?Tournoi => $record || ! ($lue = $analyse($get)) ? null : FicheTournoi::doublon($lue);

        return Action::make('importerFiche')->label('Importer une fiche tournoi')->icon(Heroicon::OutlinedDocumentArrowUp)->color('gray')
            ->modalDescription(fn (?Tournoi $record): string => $record
                ? 'La fiche complète « '.$record->nom.' » : équipes, joueurs et matchs sont retrouvés par leur nom, sans doublon.'
                : 'Une fiche texte, remplie à la main ou par une IA à partir de vos affiches, devient une édition complète : poules, équipes, joueurs, matchs, buteurs.')
            ->modalSubmitActionLabel('Importer')
            ->schema([
                FileUpload::make('fichier')->label('Fichier .txt')->storeFiles(false)->dehydrated(false)->acceptedFileTypes(['text/plain'])->maxSize(1024)
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        if ($state instanceof TemporaryUploadedFile && mb_check_encoding($contenu = (string) $state->get(), 'UTF-8')) {
                            $set('fiche', $contenu);
                        }
                    }),
                Textarea::make('fiche')->label('Ou collez la fiche')->required()->maxLength(300000)->rows(12)->live(onBlur: true)->extraInputAttributes(['class' => 'font-mono'])
                    ->placeholder("=== TOURNOI ===\nNom : …"),
                Text::make(fn (Get $get): HtmlString => self::resumeDeLaFiche($analyse($get)))->visible(fn (Get $get): bool => filled($get('fiche'))),
                Radio::make('doublon')->label(fn (Get $get, ?Tournoi $record): string => 'L’édition « '.$doublon($get, $record)?->nom.' » existe déjà. Que faire ?')
                    ->visible(fn (Get $get, ?Tournoi $record): bool => $doublon($get, $record) !== null)->required()
                    ->options(['completer' => 'La mettre à jour', 'nouvelle' => 'Créer une autre édition']),
            ])
            ->action(function (array $data, ?Tournoi $record, Action $action, Component $livewire): void {
                $lue = FicheTournoi::analyser($data['fiche']);

                try {
                    $edition = FicheTournoi::importer($lue, $record ?? (($data['doublon'] ?? null) === 'completer' ? FicheTournoi::doublon($lue) : null));
                } catch (InvalidArgumentException $erreur) {
                    Notification::make()->danger()->title('Import impossible')->body($erreur->getMessage())->persistent()->send();
                    $action->halt();
                }

                $manque = (int) EditionsPassees::butsAAttribuer($edition)->sum('manque');
                Notification::make()->success()->title('Fiche importée : « '.$edition->nom.' »')->persistent()
                    ->body($lue['stats']['equipes'].' équipe(s), '.$lue['stats']['matchs'].' match(s), '.$lue['stats']['buts'].' but(s) avec buteur.'
                        .($manque ? ' Il reste '.$manque.' but(s) sans buteur.' : '').' Vérifiez, puis publiez.')->send();
                $livewire->redirect(GererEditionPassee::getUrl(['record' => $edition]));
            });
    }

    /**
     * Ce que la fiche contient, avant l'import.
     *
     * @param  array<string, mixed>|null  $analyse
     */
    private static function resumeDeLaFiche(?array $analyse): HtmlString
    {
        if ($analyse === null) {
            return new HtmlString('');
        }

        $liste = fn (string $titre, array $lignes, bool $numerotees = true): string => $lignes === [] ? '' : '<p><strong>'.e($titre).'</strong></p><ul style="list-style:disc;padding-left:1.25rem">'
            .collect($lignes)->take(30)->map(fn (string $texte, int $ligne): string => '<li>'.($numerotees && $ligne > 0 ? 'Ligne '.$ligne.' : ' : '').e($texte).'</li>')->implode('').(count($lignes) > 30 ? '<li>… et '.(count($lignes) - 30).' de plus</li>' : '').'</ul>';
        $stats = $analyse['stats'];

        return new HtmlString('<p><strong>'.e($analyse['tournoi']['nom'] ?? 'Sans nom').'</strong> : '.$stats['poules'].' poule(s), '.$stats['equipes'].' équipe(s), '.$stats['joueurs'].' joueur(s), '
            .$stats['matchs'].' match(s), '.$stats['buts'].' but(s) avec buteur.'.($stats['aCompleter'] ? ' '.$stats['aCompleter'].' match(s) avec des buteurs à compléter.' : '').($stats['sansScore'] ? ' '.$stats['sansScore'].' sans score.' : '').'</p>'
            .$liste('À corriger avant l’import', $analyse['erreurs']).$liste('À vérifier', $analyse['avertissements']).$liste('Questions notées dans la fiche', $analyse['questions'], false));
    }

    /**
     * Fichiers texte à télécharger : le modèle vide, la consigne pour une IA, la fiche de l'édition ouverte.
     */
    public static function actionsTelecharger(): ActionGroup
    {
        $fichier = fn (string $nom, string $texte): StreamedResponse => response()->streamDownload(function () use ($texte): void {
            echo $texte;
        }, $nom, ['Content-Type' => 'text/plain; charset=UTF-8']);

        return ActionGroup::make([
            Action::make('exporterFiche')->label('La fiche de cette édition')->visible(fn (?Tournoi $record): bool => $record !== null)
                ->action(fn (Tournoi $record): StreamedResponse => $fichier('fiche-'.$record->slug.'.txt', FicheTournoi::exporter($record))),
            Action::make('modeleFiche')->label('Le modèle à remplir')->action(fn (): StreamedResponse => $fichier('fiche-tournoi-modele.txt', FicheTournoi::modele())),
            Action::make('consigneIa')->label('La consigne pour une IA')->action(fn (): StreamedResponse => $fichier('fiche-tournoi-consigne-ia.txt', FicheTournoi::consigneIa())),
        ])->label('Fiches à télécharger')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->button();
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
