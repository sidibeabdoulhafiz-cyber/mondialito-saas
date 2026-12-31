<?php

namespace App\Filament\Organisateur\Resources\Affiches;

use App\Enums\TypeAffiche;
use App\Filament\Organisateur\Resources\Affiches\Pages\ManageAffiches;
use App\Filament\Organisateur\Resources\Affiches\Pages\ModelesDAffiches;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Affiche;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Models\Partenaire;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Affiches\Contenu;
use App\Support\Affiches\PhotoAffiche;
use App\Support\Affiches\Studio;
use App\Support\Organisations\Staff;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/**
 * Studio d'affiches de l'organisateur.
 */
class AfficheResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Affiche::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $modelLabel = 'affiche';

    protected static ?string $pluralModelLabel = 'affiches';

    protected static ?int $navigationSort = 55;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && Staff::peutGerer(Filament::auth()->user(), $organisation);
    }

    public static function canCreate(): bool
    {
        return static::canViewAny() && Studio::types(Filament::getTenant()) !== [];
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function actionCreer(): Action
    {
        /** @var Organisation $organisation */
        $organisation = Filament::getTenant();
        $type = fn (Get $get): ?TypeAffiche => TypeAffiche::tryFrom((string) $get('type'));

        return Action::make('creer')->label('Créer une affiche')->icon(Heroicon::OutlinedSparkles)
            ->visible(fn (): bool => static::canCreate())
            ->modalWidth('5xl')
            // Depuis la galerie, le type et le modèle sont déjà choisis.
            ->fillForm(fn (array $arguments): array => ['cadrage' => 'centre', ...array_intersect_key($arguments, array_flip(['type', 'modele_affiche_id']))])
            ->modalDescription(fn (): ?string => ($restent = Studio::restantes($organisation)) !== null ? 'Encore '.$restent.' affiche(s) ce mois-ci.' : null)
            ->schema([
                Select::make('type')->label('Quelle affiche ?')->options(Studio::types($organisation))->required()->live()->native(false)
                    ->afterStateUpdated(fn (Set $set) => $set('modele_affiche_id', null)),
                Select::make('rencontre_id')->label('Match')->searchable()->required()->live()->visible(fn (Get $get): bool => (bool) $type($get)?->demandeUnMatch())
                    ->options(fn (Get $get): array => static::matchs($type($get)))
                    ->afterStateUpdated(function (Set $set): void {
                        $set('joueur_id', null);
                        $set('equipe_id', null);
                    }),
                Select::make('joueur_id')->label('Homme du match')->searchable()->live()->placeholder('Choisir dans les deux équipes')
                    ->visible(fn (Get $get): bool => $type($get) === TypeAffiche::HommeDuMatch && static::joueurs($get('rencontre_id')) !== [])
                    ->options(fn (Get $get): array => static::joueurs($get('rencontre_id'))),
                TextInput::make('joueur_nom')->label(fn (Get $get): string => static::joueurs($get('rencontre_id')) === [] ? 'Nom de l’homme du match' : 'Ou écrivez son nom')->maxLength(60)->live(onBlur: true)
                    ->required()->visible(fn (Get $get): bool => $type($get) === TypeAffiche::HommeDuMatch && filled($get('rencontre_id')) && blank($get('joueur_id'))),
                Radio::make('equipe_id')->label('Son équipe')->live()->required()->visible(fn (Get $get): bool => $type($get) === TypeAffiche::HommeDuMatch && filled($get('rencontre_id')) && blank($get('joueur_id')))
                    ->options(fn (Get $get): array => ($rencontre = Rencontre::query()->with(['equipeDomicile', 'equipeExterieur'])->find($get('rencontre_id'))) ? collect([$rencontre->equipeDomicile, $rencontre->equipeExterieur])->filter()->pluck('nom', 'id')->all() : []),
                Select::make('tournoi_id')->label('Tournoi')->required()->live()->native(false)->visible(fn (Get $get): bool => $type($get) !== null && ! $type($get)->demandeUnMatch())
                    ->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all())
                    ->afterStateUpdated(function (Set $set): void {
                        $set('jour', null);
                        $set('tour', null);
                        $set('poule_id', null);
                    }),
                Select::make('jour')->label('Jour')->placeholder('Tous les jours')->native(false)->live()->visible(fn (Get $get): bool => $type($get) === TypeAffiche::Programme && filled($get('tournoi_id')))
                    ->options(fn (Get $get): array => Rencontre::query()->where('tournoi_id', $get('tournoi_id'))->publies()->whereNotNull('date_heure')->orderBy('date_heure')->pluck('date_heure')
                        ->mapWithKeys(fn ($date): array => [$date->toDateString() => ucfirst($date->translatedFormat('l j F Y'))])->all()),
                Select::make('tour')->label('Tour terminé')->required()->native(false)->live()->visible(fn (Get $get): bool => $type($get) === TypeAffiche::Tour && filled($get('tournoi_id')))
                    ->options(fn (Get $get): array => ($tournoi = Tournoi::query()->find($get('tournoi_id'))) ? array_reverse(array_map(fn (array $tour): string => $tour['nom'].' ('.$tour['matchs']->count().' matchs)', Contenu::toursTermines($tournoi)), true) : [])
                    ->helperText('Un tour apparaît ici quand tous ses matchs ont leur score.'),
                Select::make('poule_id')->label('Poule')->placeholder('Toutes les poules')->native(false)->live()->visible(fn (Get $get): bool => (bool) $type($get)?->accepteUnePoule() && filled($get('tournoi_id')))
                    ->options(function (Get $get) use ($type): array {
                        $poules = Poule::query()->where('tournoi_id', $get('tournoi_id'))->orderBy('ordre')->pluck('nom', 'id')->all();

                        return count($poules) > 1 && in_array($type($get), [TypeAffiche::Poules, TypeAffiche::Classement], true)
                            ? [Studio::CHAQUE_POULE => 'Une affiche pour chaque poule ('.count($poules).' affiches)'] + $poules : $poules;
                    })
                    ->helperText('Toutes ensemble, une seule, ou une affiche pour chacune.'),
                FileUpload::make('photos')->label(fn (Get $get): string => $type($get) === TypeAffiche::HommeDuMatch ? 'Photo du joueur' : 'Photo du joueur (deux au plus : face à face)')->multiple()->maxFiles(fn (Get $get): int => $type($get) === TypeAffiche::HommeDuMatch ? 1 : 2)->storeFiles(false)->live()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240)
                    ->helperText('Portrait net, '.PhotoAffiche::COTE_MIN.' pixels au moins. Un PNG sans fond donne le meilleur résultat. Sans photo, les logos prennent la place.')
                    ->visible(fn (Get $get): bool => $type($get) !== null && ! $type($get)->estUneListe()),
                Radio::make('cadrage')->label('Où est le joueur sur la photo ?')->options(['gauche' => 'À gauche', 'centre' => 'Au centre', 'droite' => 'À droite'])->default('centre')->inline()->live()
                    ->visible(fn (Get $get): bool => filled($get('photos')) && $type($get) !== null && ! $type($get)->estUneListe()),
                Checkbox::make('accord')->label('J’ai l’accord de la personne sur la photo, ou de ses parents si elle est mineure.')->accepted()
                    ->visible(fn (Get $get): bool => filled($get('photos')) && $type($get) !== null && ! $type($get)->estUneListe()),
                ...static::champsTexte($type),
                CheckboxList::make('partenaires')->label('Partenaires à afficher')->columns(['default' => 1, 'sm' => 2])
                    ->options(fn (Get $get): array => Partenaire::query()->pourTournoi((int) (filled($get('rencontre_id')) ? Rencontre::query()->whereKey($get('rencontre_id'))->value('tournoi_id') : $get('tournoi_id')))->pluck('nom', 'id')->all())
                    ->maxItems(max(1, Studio::maxPartenaires($organisation)))->helperText('Jusqu’à '.Studio::maxPartenaires($organisation).'. Ajoutez leurs logos dans « Partenaires ».')
                    ->live()
                    ->visible(fn (Get $get): bool => $type($get) !== null && Studio::maxPartenaires($organisation) > 0 && Partenaire::query()->exists()),
                // En dernier : l'aperçu montre tout ce qui vient d'être rempli.
                static::champModele($type, static::brouillonDuFormulaire(...))->visible(fn (Get $get): bool => $type($get) !== null),
            ])
            ->modalSubmitActionLabel('Créer l’affiche')
            ->action(function (array $data, Action $action, Component $livewire) use ($organisation): void {
                try {
                    if (($data['poule_id'] ?? null) === Studio::CHAQUE_POULE) {
                        $affiches = Studio::creerParPoule($organisation, Filament::auth()->user(), $data);
                        Notification::make()->success()->title($affiches->count().' affiches prêtes, une par poule.')->send();

                        return;
                    }

                    $affiche = Studio::creer($organisation, Filament::auth()->user(), $data, Arr::wrap($data['photos'] ?? []));
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Votre affiche est prête.')->send();
                $livewire->replaceMountedAction('voir', context: ['table' => true, 'recordKey' => (string) $affiche->getKey()]);
            });
    }

    /**
     * Les modèles côte à côte, chacun dessiné avec ce que l'organisateur vient de remplir.
     *
     * @param  callable(Get): ?TypeAffiche  $type
     * @param  callable(Get): ?string  $brouillon
     */
    private static function champModele(callable $type, callable $brouillon): ViewField
    {
        return ViewField::make('modele_affiche_id')->label('Choisissez votre modèle')->view('filament.organisateur.choix-du-modele')
            ->viewData(function (Get $get) use ($type, $brouillon): array {
                $cle = $brouillon($get);

                return ['modeles' => static::modeles($type($get), $cle), 'estUnExemple' => $cle === null];
            });
    }

    /**
     * @return list<array{id: int, nom: string, image: string, forfait: ?string}>
     */
    public static function modeles(?TypeAffiche $type, ?string $brouillon = null): array
    {
        /** @var Organisation $organisation */
        $organisation = Filament::getTenant();

        return $type === null ? [] : ModeleAffiche::proposes($type)
            ->map(fn (ModeleAffiche $modele): array => ['id' => $modele->id, 'nom' => $modele->nom, 'ouvert' => $modele->estOuvert($organisation), 'forfait' => $modele->forfaitQuiLOuvre(),
                'image' => route('affiche.apercu', array_filter(['organisation' => $organisation->slug, 'modele' => $modele->id, 'type' => $type->value, 'brouillon' => $brouillon, 'v' => $brouillon ? null : substr(md5($modele->updated_at.$organisation->updated_at), 0, 8)]))])
            // Un modèle qu'aucun forfait visible n'ouvre n'a rien à faire dans la liste.
            ->filter(fn (array $modele): bool => $modele['ouvert'] || $modele['forfait'] !== null)
            ->sortByDesc('ouvert')->map(fn (array $modele): array => ['id' => $modele['id'], 'nom' => $modele['nom'], 'image' => $modele['image'], 'forfait' => $modele['ouvert'] ? null : $modele['forfait']])->values()->all();
    }

    private static function brouillonDuFormulaire(Get $get): ?string
    {
        $donnees = collect(['type', 'rencontre_id', 'tournoi_id', 'jour', 'tour', 'poule_id', 'joueur_id', 'joueur_nom', 'equipe_id', 'cadrage', 'titre', 'message', 'places', 'partenaires'])->mapWithKeys(fn (string $champ): array => [$champ => $get($champ)])->all();
        $photos = collect(Arr::wrap($get('photos')))->filter(fn (mixed $photo): bool => $photo instanceof TemporaryUploadedFile)->map(fn (TemporaryUploadedFile $photo): string => $photo->getRealPath())->values()->all();

        return Studio::brouillon(Filament::getTenant(), $donnees, $photos);
    }

    /**
     * Titres proposés pendant la saisie.
     *
     * @return list<string>
     */
    private static function idees(?TypeAffiche $type): array
    {
        return match ($type) {
            TypeAffiche::Match => ['Match d’ouverture', 'Jour de match', 'Le choc de la journée', 'Quart de finale', 'Demi-finale', 'Grande finale'],
            TypeAffiche::Resultat => ['Score final', 'Victoire', 'Qualifiés'],
            TypeAffiche::HommeDuMatch => ['Homme du match', 'Joueuse du match', 'MVP', 'Meilleur joueur'],
            TypeAffiche::Champion => ['Champion', 'Vainqueur du tournoi'],
            default => [],
        };
    }

    /**
     * @param  callable(Get): ?TypeAffiche  $type
     * @return list<TextInput>
     */
    private static function champsTexte(callable $type): array
    {
        return [
            TextInput::make('titre')->label('Titre (facultatif)')->maxLength(48)->placeholder(fn (Get $get): ?string => static::idees($type($get))[2] ?? null)->live(onBlur: true)
                ->datalist(fn (Get $get): array => static::idees($type($get)))->visible(fn (Get $get): bool => $type($get) !== null),
            TextInput::make('message')->label('Phrase (facultative)')->maxLength(110)->live(onBlur: true)->visible(fn (Get $get): bool => $type($get) !== null),
            TextInput::make('places')->label('Places et tarifs (facultatif)')->maxLength(80)->placeholder('Tribune 1 000 F · Pelouse 500 F')->live(onBlur: true)
                ->visible(fn (Get $get): bool => in_array($type($get), [TypeAffiche::Match, TypeAffiche::Tournoi], true)),
        ];
    }

    /**
     * Joueurs des deux équipes du match, rangés par équipe.
     *
     * @return array<string, array<int, string>>
     */
    private static function joueurs(int|string|null $rencontre): array
    {
        $match = filled($rencontre) ? Rencontre::query()->with(['equipeDomicile.joueurs', 'equipeExterieur.joueurs'])->find($rencontre) : null;

        return $match ? collect([$match->equipeDomicile, $match->equipeExterieur])->filter()
            ->mapWithKeys(fn (Equipe $equipe): array => [$equipe->nom => $equipe->joueurs->where('est_actif', true)->sortBy('numero')->mapWithKeys(fn (Joueur $joueur): array => [$joueur->id => trim(($joueur->numero ? 'N° '.$joueur->numero.' · ' : '').$joueur->nomComplet())])->all()])
            ->filter()->all() : [];
    }

    /**
     * @return array<int, string>
     */
    private static function matchs(?TypeAffiche $type): array
    {
        return Rencontre::query()->publies()->with(['equipeDomicile', 'equipeExterieur', 'tournoi'])
            ->when((bool) $type?->demandeUnScore(), fn (Builder $query) => $query->comptes()->orderByDesc('date_heure'), fn (Builder $query) => $query->whereNull('score_domicile')->orderByRaw('date_heure is null')->orderBy('date_heure'))
            ->limit(300)->get()
            ->mapWithKeys(fn (Rencontre $rencontre): array => [$rencontre->id => $rencontre->affiche().' · '.($rencontre->date_heure?->format('d/m H\hi') ?? 'sans date').' · '.$rencontre->tournoi->nom])->all();
    }

    public static function lien(Affiche $affiche, string $format): string
    {
        return route('affiche', ['organisation' => Filament::getTenant()->slug, 'affiche' => $affiche->ulid, 'format' => $format]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur', 'poule', 'joueur']))
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('apercu')->label('')->state(fn (Affiche $record): string => static::lien($record, 'portrait').'?v='.$record->updated_at->timestamp)->imageHeight(120)->extraImgAttributes(['loading' => 'lazy']),
                TextColumn::make('type')->label('Affiche')->weight('bold')->wrap()->formatStateUsing(fn (TypeAffiche $state): string => $state->libelle())
                    ->description(fn (Affiche $record): string => collect([$record->rencontre?->affiche() ?? $record->tournoi->nom, $record->jour?->translatedFormat('j F'), $record->poule?->nom, $record->nomDuJoueur()])->filter()->implode(' · ')),
                TextColumn::make('created_at')->label('Créée')->since()->visibleFrom('md'),
            ])
            ->recordAction('voir')
            ->recordActions([
                Action::make('voir')->label('Voir et télécharger')->icon(Heroicon::OutlinedArrowDownTray)->iconButton()
                    ->modalHeading(fn (Affiche $record): string => $record->type->libelle())->modalWidth('lg')
                    ->modalContent(fn (Affiche $record) => view('filament.organisateur.affiche', ['affiche' => $record, 'imprimer' => Studio::peutImprimer(Filament::getTenant())]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                ActionGroup::make([
                    Action::make('modifier')->label('Changer le modèle ou les textes')->icon(Heroicon::OutlinedPencilSquare)->modalWidth('5xl')
                        ->fillForm(fn (Affiche $record): array => $record->only(['modele_affiche_id', 'titre', 'message', 'places']))
                        ->schema(fn (Affiche $record): array => [...static::champsTexte(fn (): TypeAffiche => $record->type),
                            static::champModele(fn (): TypeAffiche => $record->type, fn (Get $get): ?string => Studio::brouillon(Filament::getTenant(), [...$record->only(['tournoi_id', 'rencontre_id', 'poule_id', 'tour', 'joueur_id', 'joueur_nom', 'equipe_id', 'cadrage', 'partenaires']), 'type' => $record->type->value, 'jour' => $record->jour?->toDateString(),
                                'titre' => $get('titre'), 'message' => $get('message'), 'places' => $get('places')], $record->photos ?? []))])
                        ->action(function (Affiche $record, array $data): void {
                            Studio::modifier($record, Filament::auth()->user(), $data);
                            Notification::make()->success()->title('Affiche refaite.')->send();
                        }),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('Aucune affiche')
            ->emptyStateDescription('Lancement, match, résultats, classement : créez votre première affiche.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAffiches::route('/'), 'modeles' => ModelesDAffiches::route('/modeles')];
    }
}
