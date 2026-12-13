<?php

namespace App\Filament\Organisateur\Resources\Equipes;

use App\Enums\StatutEquipe;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Equipes\Pages\EditEquipe;
use App\Filament\Organisateur\Resources\Equipes\Pages\ListEquipes;
use App\Filament\Organisateur\Resources\Equipes\RelationManagers\JoueursRelationManager;
use App\Models\Equipe;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Les équipes inscrites aux tournois de l'organisation : l'organisation valide, refuse ou disqualifie.
 */
class EquipeResource extends Resource
{
    protected static ?string $model = Equipe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'équipe';

    protected static ?string $pluralModelLabel = 'équipes';

    protected static ?string $recordTitleAttribute = 'nom';

    public static function getNavigationBadge(): ?string
    {
        $aValider = Equipe::query()->where('statut', StatutEquipe::EnAttente)->count();

        return $aValider > 0 ? (string) $aValider : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Inscriptions à valider';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nom')->label('Nom de l’équipe')->required()->minLength(2)->maxLength(60),
                TextInput::make('ville')->label('Ville ou quartier')->maxLength(80),
                TextInput::make('entraineur')->label('Entraîneur')->helperText('Seul son nom est publié.')->maxLength(120),
                TextInput::make('telephone')->label('Téléphone du président')->tel()->required()
                    ->regex('/^[0-9 +().-]{8,20}$/')
                    ->validationMessages(['regex' => 'Numéro de téléphone invalide.']),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tournoi', 'president']))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw('case statut when ? then 0 when ? then 1 else 2 end', [StatutEquipe::EnAttente->value, StatutEquipe::Inscrite->value])
                ->orderBy('nom'))
            ->columns([
                TextColumn::make('nom')->label('Équipe')->searchable()->weight('bold')
                    ->description(fn (Equipe $record): ?string => $record->ville),
                TextColumn::make('tournoi.nom')->label('Tournoi')->toggleable(),
                TextColumn::make('president.name')->label('Président')->placeholder('-')
                    ->description(fn (Equipe $record): ?string => $record->telephone),
                TextColumn::make('statut')->label('Inscription')->badge(),
                TextColumn::make('created_at')->label('Envoyée le')->date('d/m/Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('tournoi')->label('Tournoi')->relationship('tournoi', 'nom'),
                SelectFilter::make('statut')->label('Inscription')->options(StatutEquipe::class),
            ])
            ->recordActions([
                static::actionInscrire(),
                ActionGroup::make([
                    Action::make('refuser')->label('Refuser l’inscription')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (Equipe $record): bool => static::peutPasserA($record, StatutEquipe::Refusee))
                        ->schema([
                            Textarea::make('motif')->label('Motif (montré au président)')->rows(3)->maxLength(300),
                        ])
                        ->action(fn (Equipe $record, array $data) => static::decider($record, StatutEquipe::Refusee, $data['motif'] ?? null)),
                    Action::make('disqualifier')->label('Disqualifier')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (Equipe $record): bool => static::peutPasserA($record, StatutEquipe::Disqualifiee))
                        ->requiresConfirmation()
                        ->modalDescription('L’équipe ne joue plus et son effectif est figé.')
                        ->action(fn (Equipe $record) => static::decider($record, StatutEquipe::Disqualifiee)),
                    Action::make('remettreAValider')->label('Remettre à valider')->icon(Heroicon::OutlinedClock)
                        ->visible(fn (Equipe $record): bool => static::peutPasserA($record, StatutEquipe::EnAttente))
                        ->action(fn (Equipe $record) => static::decider($record, StatutEquipe::EnAttente)),
                    EditAction::make()->label('Modifier'),
                    DeleteAction::make()->label('Supprimer l’inscription')
                        ->modalDescription('Seule une inscription encore à valider se supprime : la place et le nom sont libérés.'),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('inscrireLaSelection')->label('Inscrire la sélection')->icon(Heroicon::OutlinedCheckBadge)
                    ->requiresConfirmation()
                    ->authorize(fn (): bool => auth()->user()->can('decider', Equipe::class))
                    ->action(function (Collection $records): void {
                        $records->filter(fn (Equipe $equipe): bool => $equipe->statut !== StatutEquipe::Inscrite)
                            ->each(fn (Equipe $equipe) => static::decider($equipe, StatutEquipe::Inscrite));
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Aucune équipe')
            ->emptyStateDescription('Les présidents d’équipe inscrivent leurs équipes en ligne quand un tournoi a ses inscriptions ouvertes.');
    }

    private static function actionInscrire(): Action
    {
        return Action::make('inscrire')->label('Inscrire')->icon(Heroicon::OutlinedCheckBadge)->color('success')->button()
            ->visible(fn (Equipe $record): bool => static::peutPasserA($record, StatutEquipe::Inscrite))
            ->requiresConfirmation(fn (Equipe $record): bool => (int) $record->tournoi->montant_inscription > 0)
            ->modalHeading('Inscrire cette équipe ?')
            ->modalDescription(fn (Equipe $record): string => 'Frais d’inscription : '.number_format((int) $record->tournoi->montant_inscription, 0, ',', ' ')
                .' F. Confirmez-vous les avoir reçus (ou accorder une exonération) ?')
            ->action(fn (Equipe $record) => static::decider($record, StatutEquipe::Inscrite));
    }

    private static function peutPasserA(Equipe $equipe, StatutEquipe $statut): bool
    {
        return $equipe->statut->peutPasserA($statut) && auth()->user()->can('changerStatut', $equipe);
    }

    private static function decider(Equipe $equipe, StatutEquipe $statut, ?string $motif = null): void
    {
        abort_unless(auth()->user()->can('changerStatut', $equipe), 403);

        try {
            $equipe->changerStatut($statut, $motif);
        } catch (RegleTournoiEnfreinte $exception) {
            Notification::make()->danger()->title($equipe->nom.' : '.$exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($equipe->nom.' : '.mb_strtolower($statut->getLabel()))->send();
    }

    public static function getRelations(): array
    {
        return [
            JoueursRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEquipes::route('/'),
            'edit' => EditEquipe::route('/{record}/modifier'),
        ];
    }
}
