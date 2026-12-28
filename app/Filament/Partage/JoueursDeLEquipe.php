<?php

namespace App\Filament\Partage;

use App\Enums\PosteJoueur;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Licence;
use App\Support\Equipes\Effectif;
use App\Support\Tournois\Suspensions;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Effectif d'une équipe, commun à l'espace équipe (président) et à l'espace organisateur.
 *
 * @property-read Equipe $ownerRecord
 */
abstract class JoueursDeLEquipe extends RelationManager
{
    protected static string $relationship = 'joueurs';

    protected static ?string $title = 'Effectif';

    protected static ?string $modelLabel = 'joueur';

    /**
     * @var Collection<int, Licence>|null
     */
    protected ?Collection $licencesDuTournoi = null;

    /** Dossier provisoire des photos envoyées, avant leur réenregistrement. */
    private const DOSSIER_ENVOIS = 'joueurs/envois';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var Equipe $ownerRecord */
        return Effectif::peutGerer(Filament::auth()->user(), $ownerRecord)
            || ($ownerRecord->organisation->roleDe(Filament::auth()->user())?->estStaff() ?? false);
    }

    /**
     * Actions propres à chaque espace, ajoutées à celles de l'effectif.
     *
     * @return list<Action>
     */
    abstract protected function actionsDeLEspace(): array;

    /**
     * Actions d'en-tête propres à chaque espace.
     *
     * @return list<Action>
     */
    protected function actionsDEnTete(): array
    {
        return [];
    }

    /**
     * Licences des joueurs pour le tournoi de l'équipe, par joueur.
     *
     * @return Collection<int, Licence>
     */
    protected function licences(): Collection
    {
        return $this->licencesDuTournoi ??= Licence::query()->where('tournoi_id', $this->ownerRecord->tournoi_id)
            ->where('equipe_id', $this->ownerRecord->id)->get()->keyBy('joueur_id');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('inconnu', false)->orderByDesc('est_actif')->orderBy('nom')->orderBy('prenom'))
            ->description(fn (): Htmlable => $this->resume())
            ->columns([
                ImageColumn::make('photo')->label('')->disk('public')->circular()->imageSize(40),
                TextColumn::make('numero')->label('N°')->placeholder('-'),
                TextColumn::make('nom')->label('Joueur')->weight('bold')
                    ->formatStateUsing(fn (Joueur $record): string => $record->nomComplet())
                    ->description(fn (Joueur $record): ?string => $record->poste?->getLabel()),
                TextColumn::make('date_naissance')->label('Âge')->placeholder('-')
                    ->formatStateUsing(fn (Joueur $record): string => $record->date_naissance->age.' ans')
                    ->visibleFrom('md'),
                TextColumn::make('licence')->label('Licence')->badge()->placeholder(fn (Joueur $record): string => $this->sansLicence($record))
                    ->state(fn (Joueur $record): ?string => $this->licences()->get($record->id)?->numero_licence)
                    ->color(fn (Joueur $record): string => $this->licences()->get($record->id)?->statut->getColor() ?? 'gray'),
                TextColumn::make('retrait_demande_at')->label('Retrait')->badge()->color('warning')->placeholder('')
                    ->formatStateUsing(fn (): string => 'Retrait demandé')
                    ->tooltip(fn (Joueur $record): ?string => $record->retrait_motif),
                TextColumn::make('est_actif')->label('')->badge()->color('gray')
                    ->formatStateUsing(fn (bool $state): string => $state ? '' : 'Désactivé')
                    ->visible(fn (): bool => $this->ownerRecord->joueurs()->where('est_actif', false)->exists()),
            ])
            ->headerActions([$this->actionAjouter(), ...$this->actionsDEnTete()])
            ->recordActions([
                $this->actionModifier(),
                ...$this->actionsDeLEspace(),
            ])
            ->emptyStateHeading('Aucun joueur')
            ->emptyStateDescription('Ajoutez les joueurs de l’équipe : nom, prénom, poste, numéro de maillot, photo.');
    }

    /**
     * @return list<Component>
     */
    public static function formulaire(): array
    {
        return [
            TextInput::make('prenom')->label('Prénom')->required()->minLength(2)->maxLength(80)
                ->validationMessages(['required' => 'Indiquez le prénom du joueur.']),
            TextInput::make('nom')->label('Nom')->required()->minLength(2)->maxLength(80)
                ->validationMessages(['required' => 'Indiquez le nom du joueur.']),
            Select::make('poste')->label('Poste')->options(PosteJoueur::class),
            TextInput::make('numero')->label('Numéro de maillot')->integer()->minValue(0)->maxValue(99)
                ->validationMessages(['max' => 'Numéro de maillot entre 0 et 99.', 'min' => 'Numéro de maillot entre 0 et 99.']),
            DatePicker::make('date_naissance')->label('Date de naissance (facultative)')
                ->maxDate(now()->subYears(Effectif::AGE_MINIMUM))
                ->minDate(now()->subYears(Effectif::AGE_MAXIMUM))
                ->validationMessages([
                    'before_or_equal' => 'Un joueur doit avoir au moins '.Effectif::AGE_MINIMUM.' ans : vérifiez la date de naissance.',
                    'after_or_equal' => 'Date de naissance invraisemblable : vérifiez l’année.',
                ]),
            FileUpload::make('photo')->label('Photo (facultative)')
                ->disk('public')
                ->directory(self::DOSSIER_ENVOIS)
                ->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(5120)
                ->imageEditor()
                ->imageCropAspectRatio('1:1')
                ->imageResizeMode('cover')
                ->imageResizeTargetWidth((string) Effectif::TAILLE_PHOTO)
                ->imageResizeTargetHeight((string) Effectif::TAILLE_PHOTO)
                ->helperText('Recadrez et tournez la photo avec le crayon. JPG, PNG ou WebP, 5 Mo au plus.')
                ->validationMessages([
                    'image' => 'Choisissez une photo (JPG, PNG ou WebP).',
                    'max' => 'La photo ne doit pas dépasser 5 Mo.',
                ]),
        ];
    }

    protected function sansLicence(Joueur $joueur): string
    {
        return 'Sans licence';
    }

    /**
     * @return list<string>
     */
    protected function resumeDesLicences(): array
    {
        return [];
    }

    private function resume(): Htmlable
    {
        $equipe = $this->ownerRecord;
        $plafond = Effectif::plafond($equipe);
        $actifs = Effectif::nombreActifs($equipe);

        $lignes = [
            e($actifs.' joueur'.($actifs > 1 ? 's' : '').($plafond ? ' sur '.$plafond.' au maximum' : '')),
            ...array_map(fn (string $ligne): string => '<strong>'.e($ligne).'</strong>', $this->resumeDesLicences()),
            ...array_map(fn (string $regle): string => '• '.e($regle), Effectif::regles($equipe)),
            ...array_map(fn (string $ligne): string => '<strong>'.e($ligne).'</strong>', self::verrou($equipe)),
        ];

        $suspensions = Suspensions::auProchainMatch($equipe);

        if ($suspensions['joueurs']->isNotEmpty()) {
            $lignes[] = '<strong>'.e('Suspendu'.($suspensions['joueurs']->count() > 1 ? 's' : '').' pour le prochain match ('.$suspensions['match']->numero.') : '
                .$suspensions['joueurs']->map(fn (Joueur $joueur): string => $joueur->nomComplet())->implode(', ').'.').'</strong>';
        }

        return new HtmlString(implode('<br>', $lignes));
    }

    /**
     * Tournoi fermé : effectif verrouillé, demande exceptionnelle en cours, autorisation ou dernière réponse.
     *
     * @return list<string>
     */
    private static function verrou(Equipe $equipe): array
    {
        if (! $equipe->tournoiFerme()) {
            return [];
        }

        if ($equipe->estDeverrouillee()) {
            return ['Tournoi fermé : modifications exceptionnellement autorisées jusqu’au '.$equipe->deverrouille_jusqu_au->translatedFormat('j F à H\hi').'.'];
        }

        return array_values(array_filter([
            'Tournoi fermé : modifications impossibles.',
            $equipe->deverrouillage_demande_at
                ? 'Demande exceptionnelle envoyée le '.$equipe->deverrouillage_demande_at->format('d/m').' : en cours d’étude.'
                : ($equipe->deverrouillage_reponse ? 'Dernière demande exceptionnelle : '.$equipe->deverrouillage_reponse.'.' : null),
        ]));
    }

    private function actionAjouter(): Action
    {
        return Action::make('ajouter')->label('Ajouter un joueur')->icon(Heroicon::OutlinedUserPlus)
            ->visible(fn (): bool => Effectif::peutGerer(Filament::auth()->user(), $this->ownerRecord) && Effectif::peutModifier($this->ownerRecord, Filament::auth()->user()))
            ->schema(static::formulaire())
            ->modalSubmitActionLabel('Ajouter')
            ->action(function (array $data, Action $action): void {
                $this->appliquer($action, fn () => Effectif::ajouter(Filament::auth()->user(), $this->ownerRecord, $this->avecPhoto($data)),
                    trim($data['prenom'].' '.$data['nom']).' est ajouté à l’effectif.');
            });
    }

    private function actionModifier(): Action
    {
        return Action::make('modifier')->label('Corriger')->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => Effectif::peutGerer(Filament::auth()->user(), $this->ownerRecord) && Effectif::peutModifier($this->ownerRecord, Filament::auth()->user()))
            ->fillForm(fn (Joueur $record): array => [
                'prenom' => $record->prenom,
                'nom' => $record->nom,
                'poste' => $record->poste,
                'numero' => $record->numero,
                'date_naissance' => $record->date_naissance?->toDateString(),
                'photo' => $record->photo,
            ])
            ->schema(static::formulaire())
            ->modalSubmitActionLabel('Enregistrer')
            ->action(function (Joueur $record, array $data, Action $action): void {
                $this->appliquer($action, fn () => Effectif::corriger(Filament::auth()->user(), $record, $this->avecPhoto($data)), 'Joueur corrigé.');
            });
    }

    protected function actionDemanderLeRetrait(): Action
    {
        return Action::make('demanderRetrait')->label('Demander le retrait')->icon(Heroicon::OutlinedUserMinus)->color('danger')
            ->visible(fn (Joueur $record): bool => $record->retrait_demande_at === null && $record->est_actif)
            ->schema([
                Textarea::make('motif')->label('Pourquoi ce joueur doit-il être retiré ?')->required()->minLength(5)->maxLength(300)
                    ->validationMessages(['required' => 'Expliquez en quelques mots pourquoi ce joueur doit être retiré.', 'min' => 'Expliquez en quelques mots pourquoi ce joueur doit être retiré.']),
            ])
            ->modalSubmitActionLabel('Envoyer la demande')
            ->action(function (Joueur $record, array $data, Action $action): void {
                $this->appliquer($action, fn () => Effectif::demanderRetrait(Filament::auth()->user(), $record, $data['motif']),
                    'Demande de retrait envoyée : l’organisation vous répondra.');
            });
    }

    protected function actionAnnulerLaDemande(): Action
    {
        return Action::make('annulerDemande')->label('Annuler la demande de retrait')->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (Joueur $record): bool => $record->retrait_demande_at !== null)
            ->action(function (Joueur $record, Action $action): void {
                $this->appliquer($action, fn () => Effectif::annulerDemande(Filament::auth()->user(), $record), 'Demande de retrait annulée.');
            });
    }

    /**
     * Une nouvelle photo est réenregistrée ; la photo actuelle est gardée telle quelle.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function avecPhoto(array $data): array
    {
        if (filled($data['photo'] ?? null) && str_starts_with($data['photo'], self::DOSSIER_ENVOIS.'/')) {
            $data['photo'] = Effectif::enregistrerPhoto($data['photo']);
        }

        return $data;
    }

    /**
     * Applique une règle de l'effectif : son refus s'affiche et la fenêtre reste ouverte pour corriger.
     */
    protected function appliquer(Action $action, callable $traitement, string $succes): void
    {
        try {
            $traitement();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

            $action->halt();
        }

        Notification::make()->success()->title($succes)->send();
    }
}
