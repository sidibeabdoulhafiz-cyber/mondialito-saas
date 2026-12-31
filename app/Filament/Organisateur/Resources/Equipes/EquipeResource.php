<?php

namespace App\Filament\Organisateur\Resources\Equipes;

use App\Enums\StatutEquipe;
use App\Enums\StatutPaiement;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Equipes\Pages\EditEquipe;
use App\Filament\Organisateur\Resources\Equipes\Pages\ListEquipes;
use App\Filament\Organisateur\Resources\Equipes\RelationManagers\JoueursRelationManager;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Equipe;
use App\Models\Paiement;
use App\Support\Equipes\Effectif;
use App\Support\Paiements\Paiements;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use UnitEnum;
use ZipArchive;

/**
 * Les équipes inscrites aux tournois de l'organisation : l'organisation valide, refuse ou disqualifie.
 */
class EquipeResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Equipe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Equipes;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'équipe';

    protected static ?string $pluralModelLabel = 'équipes';

    protected static ?string $recordTitleAttribute = 'nom';

    public static function getNavigationBadge(): ?string
    {
        $aTraiter = Equipe::query()->where('statut', StatutEquipe::EnAttente)->count()
            + Equipe::query()->whereNotNull('deverrouillage_demande_at')->count();

        return $aTraiter > 0 ? (string) $aTraiter : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Inscriptions à valider et demandes exceptionnelles des présidents';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([Section::make('Fiche de l’équipe')->columns(2)->columnSpanFull()->schema([
                TextInput::make('nom')->label('Nom de l’équipe')->required()->minLength(2)->maxLength(60),
                ChampImage::carre('logo', 'equipes/logos')->label('Logo (facultatif)')->helperText('Il apparaît sur le site, les affiches et les visuels à partager.'),
                TextInput::make('ville')->label('Ville ou quartier')->maxLength(80),
                TextInput::make('entraineur')->label('Entraîneur')->helperText('Seul son nom est publié.')->maxLength(120),
                TextInput::make('telephone')->label('Téléphone du président')->tel()->required()
                    ->regex('/^[0-9 +().-]{8,20}$/')
                    ->validationMessages(['regex' => 'Numéro de téléphone invalide.']),
            ])]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tournoi', 'president', 'paiements']))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw('case statut when ? then 0 when ? then 1 when ? then 2 else 3 end', [StatutEquipe::EnAttente->value, StatutEquipe::ListeAttente->value, StatutEquipe::Inscrite->value])
                ->orderBy('nom'))
            ->columns([
                ImageColumn::make('logo')->label('')->disk('public')->circular()->imageSize(36)->visibleFrom('md'),
                TextColumn::make('nom')->label('Équipe')->searchable()->weight('bold')
                    ->description(fn (Equipe $record): ?string => $record->ville),
                TextColumn::make('tournoi.nom')->label('Tournoi')->toggleable(),
                TextColumn::make('president.name')->label('Président')->placeholder('-')
                    ->description(fn (Equipe $record): ?string => $record->telephone),
                TextColumn::make('statut')->label('Inscription')->badge()
                    ->description(fn (Equipe $record): ?string => static::etatDesFrais($record)),
                TextColumn::make('deverrouillage_demande_at')->label('Demande exceptionnelle')->badge()->color('warning')
                    ->formatStateUsing(fn ($state): string => 'Le '.$state->format('d/m'))
                    ->description(fn (Equipe $record): ?string => $record->deverrouillage_motif)
                    ->placeholder('-')->wrap()->toggleable(),
                TextColumn::make('created_at')->label('Envoyée le')->date('d/m/Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('tournoi')->label('Tournoi')->relationship('tournoi', 'nom'),
                SelectFilter::make('statut')->label('Inscription')->options(StatutEquipe::class),
                Filter::make('demandes')->label('Demandes exceptionnelles')->query(fn (Builder $query) => $query->whereNotNull('deverrouillage_demande_at')),
            ])
            ->recordActions([
                static::actionInscrire(),
                static::actionRepondreALaDemande(),
                ActionGroup::make([
                    Action::make('ouvrirModif')->label('Autoriser des modifications')->icon(Heroicon::OutlinedLockOpen)
                        ->visible(fn (Equipe $record): bool => static::peutDecider() && $record->estEnLice() && $record->tournoiFerme()
                            && ! $record->deverrouillage_demande_at && ! $record->estDeverrouillee())
                        ->modalDescription('Le tournoi est fermé : le président ne peut plus modifier ses joueurs. Autorisez-le pour une durée limitée.')
                        ->schema([static::champDuree(1)])
                        ->action(function (Equipe $record, array $data): void {
                            Effectif::accorderDeverrouillage($record, (int) $data['jours']);
                            Notification::make()->success()->title($record->nom.' peut modifier ses joueurs jusqu’au '.$record->deverrouille_jusqu_au->translatedFormat('j F').'.')->send();
                        }),
                    Action::make('fermerModif')->label('Retirer l’autorisation')->icon(Heroicon::OutlinedLockClosed)
                        ->visible(fn (Equipe $record): bool => static::peutDecider() && $record->estDeverrouillee())
                        ->requiresConfirmation()
                        ->action(fn (Equipe $record) => Effectif::retirerDeverrouillage($record)),
                    Action::make('telechargerLogo')->label('Télécharger le logo')->icon(Heroicon::OutlinedArrowDownTray)
                        ->visible(fn (Equipe $record): bool => filled($record->logo))
                        ->action(fn (Equipe $record): ?Response => static::telechargerLogos(collect([$record]))),
                    Action::make('refuser')->label('Refuser l’inscription')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (Equipe $record): bool => static::peutPasserA($record, StatutEquipe::Refusee))
                        ->schema([
                            Textarea::make('motif')->label('Motif (montré au président)')->rows(3)->maxLength(300),
                        ])
                        ->action(fn (Equipe $record, array $data) => static::decider($record, StatutEquipe::Refusee, $data['motif'] ?? null)),
                    Action::make('rembourse')->label('Noter les frais remboursés')->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (Equipe $record): bool => static::peutDecider() && ! $record->statut->occupeUnePlace() && static::paiementConfirme($record) !== null)
                        ->requiresConfirmation()
                        ->modalDescription('À confirmer seulement une fois l’argent rendu au président : le registre des ventes reçoit l’écriture inverse.')
                        ->action(function (Equipe $record): void {
                            Paiements::noterRemboursement(static::paiementConfirme($record), auth()->user());
                            Notification::make()->success()->title('Remboursement noté dans le registre des ventes.')->send();
                        }),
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
                        ->modalDescription('Seule une inscription encore à valider se supprime : la place et le nom sont libérés.')
                        ->action(fn (Equipe $record) => static::supprimer($record)),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('telechargerLesLogos')->label('Télécharger les logos')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (Collection $records): ?Response => static::telechargerLogos($records))->deselectRecordsAfterCompletion(),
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

    /**
     * Tournoi fermé : le président a demandé une modification exceptionnelle de son effectif.
     */
    private static function actionRepondreALaDemande(): Action
    {
        return Action::make('accorderModif')->label('Demande exceptionnelle')->icon(Heroicon::OutlinedLockOpen)->color('warning')->button()
            ->visible(fn (Equipe $record): bool => static::peutDecider() && $record->deverrouillage_demande_at !== null)
            ->modalHeading(fn (Equipe $record): string => 'Demande de '.$record->nom)
            ->modalDescription(fn (Equipe $record): string => 'Tournoi fermé. Le président demande : « '.$record->deverrouillage_motif.' »')
            ->schema([
                static::champDuree(3),
                Textarea::make('reponse')->label('Réponse en cas de refus (montrée au président)')->rows(2)->maxLength(300),
            ])
            ->modalSubmitActionLabel('Accorder')
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('refuserModif', ['refus' => true])->label('Refuser')->color('danger'),
            ])
            ->action(function (Equipe $record, array $data, array $arguments): void {
                if ($arguments['refus'] ?? false) {
                    Effectif::refuserDeverrouillage($record, $data['reponse'] ?? null);
                    Notification::make()->warning()->title('Demande de '.$record->nom.' refusée.')->send();

                    return;
                }

                Effectif::accorderDeverrouillage($record, (int) $data['jours']);
                Notification::make()->success()->title($record->nom.' peut modifier ses joueurs jusqu’au '.$record->deverrouille_jusqu_au->translatedFormat('j F').'.')->send();
            });
    }

    private static function champDuree(int $parDefaut): Select
    {
        return Select::make('jours')->label('Durée de l’autorisation')->options([1 => '24 heures', 3 => '3 jours', 7 => '7 jours'])->default($parDefaut)->required();
    }

    private static function peutDecider(): bool
    {
        return auth()->user()?->can('decider', Equipe::class) ?? false;
    }

    private static function actionInscrire(): Action
    {
        return Action::make('inscrire')->label('Inscrire')->icon(Heroicon::OutlinedCheckBadge)->color('success')->button()
            ->visible(fn (Equipe $record): bool => static::peutPasserA($record, StatutEquipe::Inscrite))
            ->requiresConfirmation(fn (Equipe $record): bool => (int) $record->tournoi->montant_inscription > 0 && static::paiementConfirme($record) === null)
            ->modalHeading('Inscrire cette équipe ?')
            ->modalDescription(fn (Equipe $record): string => 'Frais d’inscription : '.number_format((int) $record->tournoi->montant_inscription, 0, ',', ' ')
                .' F. Confirmez-vous les avoir reçus (ou accorder une exonération) ?')
            ->action(fn (Equipe $record) => static::decider($record, StatutEquipe::Inscrite));
    }

    private static function paiementConfirme(Equipe $equipe): ?Paiement
    {
        return $equipe->paiements->firstWhere('statut', StatutPaiement::Valide);
    }

    private static function etatDesFrais(Equipe $equipe): ?string
    {
        $paiement = $equipe->paiements->sortByDesc('id')->first();

        return match ($paiement?->statut) {
            StatutPaiement::Valide => 'Frais payés en ligne',
            StatutPaiement::EnAttente => 'Paiement en ligne attendu',
            StatutPaiement::EnVerification => 'Reçu Wave à vérifier',
            StatutPaiement::Refuse => 'Reçu Wave refusé',
            StatutPaiement::Rembourse => 'Frais remboursés',
            default => null,
        };
    }

    private static function supprimer(Equipe $equipe): void
    {
        try {
            $equipe->annuler();
            Notification::make()->success()->title('Inscription supprimée.')->send();
        } catch (RegleTournoiEnfreinte $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        }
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

    /**
     * Logos des équipes choisies : un fichier .zip, ou le logo seul s'il n'y en a qu'un (repris de Mondialito Sports).
     *
     * @param  Collection<int, Equipe>  $equipes
     */
    public static function telechargerLogos(Collection $equipes): ?Response
    {
        $disque = Storage::disk('public');
        $avecLogo = $equipes->filter(fn (Equipe $equipe): bool => filled($equipe->logo) && $disque->exists($equipe->logo))->values();
        $nom = fn (Equipe $equipe): string => 'logo-'.Str::slug($equipe->nom).'-'.$equipe->id.'.'.pathinfo((string) $equipe->logo, PATHINFO_EXTENSION);

        if ($avecLogo->isEmpty()) {
            Notification::make()->warning()->title('Aucune des équipes choisies n’a de logo.')->send();

            return null;
        }

        if ($avecLogo->count() === 1) {
            return $disque->download($avecLogo[0]->logo, $nom($avecLogo[0]));
        }

        $chemin = (string) tempnam(sys_get_temp_dir(), 'logos');
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::OVERWRITE);
        $avecLogo->each(fn (Equipe $equipe) => $zip->addFromString($nom($equipe), (string) $disque->get($equipe->logo)));
        $zip->close();

        return response()->download($chemin, 'logos-equipes-'.now()->format('Y-m-d').'.zip')->deleteFileAfterSend();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEquipes::route('/'),
            'edit' => EditEquipe::route('/{record}/modifier'),
        ];
    }
}
