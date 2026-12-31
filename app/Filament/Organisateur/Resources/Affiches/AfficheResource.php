<?php

namespace App\Filament\Organisateur\Resources\Affiches;

use App\Enums\TypeAffiche;
use App\Filament\Organisateur\Resources\Affiches\Pages\ManageAffiches;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Affiche;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Models\Partenaire;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Affiches\Dessin;
use App\Support\Affiches\PhotoAffiche;
use App\Support\Affiches\Studio;
use App\Support\Marque;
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
            ->modalWidth('3xl')
            ->modalDescription(fn (): ?string => ($restent = Studio::restantes($organisation)) !== null ? 'Encore '.$restent.' affiche(s) ce mois-ci.' : null)
            ->schema([
                Select::make('type')->label('Quelle affiche ?')->options(Studio::types($organisation))->required()->live()->native(false)
                    ->afterStateUpdated(fn (Set $set) => $set('modele_affiche_id', null)),
                Select::make('rencontre_id')->label('Match')->searchable()->required()->live()->visible(fn (Get $get): bool => (bool) $type($get)?->demandeUnMatch())
                    ->options(fn (Get $get): array => static::matchs($type($get))),
                Select::make('tournoi_id')->label('Tournoi')->required()->live()->native(false)->visible(fn (Get $get): bool => $type($get) !== null && ! $type($get)->demandeUnMatch())
                    ->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all())
                    ->afterStateUpdated(function (Set $set): void {
                        $set('jour', null);
                        $set('poule_id', null);
                    }),
                Select::make('jour')->label('Jour')->placeholder('Tous les jours')->native(false)->visible(fn (Get $get): bool => $type($get) === TypeAffiche::Programme && filled($get('tournoi_id')))
                    ->options(fn (Get $get): array => Rencontre::query()->where('tournoi_id', $get('tournoi_id'))->publies()->whereNotNull('date_heure')->orderBy('date_heure')->pluck('date_heure')
                        ->mapWithKeys(fn ($date): array => [$date->toDateString() => ucfirst($date->translatedFormat('l j F Y'))])->all()),
                Select::make('poule_id')->label('Poule')->placeholder('Toutes les poules')->native(false)->visible(fn (Get $get): bool => (bool) $type($get)?->accepteUnePoule() && filled($get('tournoi_id')))
                    ->options(fn (Get $get): array => Poule::query()->where('tournoi_id', $get('tournoi_id'))->orderBy('ordre')->pluck('nom', 'id')->all()),
                static::champModele($type)->visible(fn (Get $get): bool => $type($get) !== null),
                FileUpload::make('photos')->label('Photo du joueur (deux au plus : face à face)')->multiple()->maxFiles(2)->storeFiles(false)->live()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240)
                    ->helperText('Portrait net, '.PhotoAffiche::COTE_MIN.' pixels au moins. Un PNG sans fond donne le meilleur résultat. Sans photo, les logos prennent la place.')
                    ->visible(fn (Get $get): bool => $type($get) !== null && ! $type($get)->estUneListe()),
                Radio::make('cadrage')->label('Où est le joueur sur la photo ?')->options(['gauche' => 'À gauche', 'centre' => 'Au centre', 'droite' => 'À droite'])->default('centre')->inline()
                    ->visible(fn (Get $get): bool => filled($get('photos')) && $type($get) !== null && ! $type($get)->estUneListe()),
                Checkbox::make('accord')->label('J’ai l’accord de la personne sur la photo, ou de ses parents si elle est mineure.')->accepted()
                    ->visible(fn (Get $get): bool => filled($get('photos')) && $type($get) !== null && ! $type($get)->estUneListe()),
                ...static::champsTexte($type),
                CheckboxList::make('partenaires')->label('Partenaires à afficher')->columns(['default' => 1, 'sm' => 2])
                    ->options(fn (Get $get): array => Partenaire::query()->pourTournoi((int) (filled($get('rencontre_id')) ? Rencontre::query()->whereKey($get('rencontre_id'))->value('tournoi_id') : $get('tournoi_id')))->pluck('nom', 'id')->all())
                    ->maxItems(max(1, Studio::maxPartenaires($organisation)))->helperText('Jusqu’à '.Studio::maxPartenaires($organisation).'. Ajoutez leurs logos dans « Partenaires ».')
                    ->visible(fn (Get $get): bool => $type($get) !== null && Studio::maxPartenaires($organisation) > 0 && Partenaire::query()->exists()),
            ])
            ->modalSubmitActionLabel('Créer l’affiche')
            ->action(function (array $data, Action $action, Component $livewire) use ($organisation): void {
                try {
                    $affiche = Studio::creer($organisation, Filament::auth()->user(), $data, Arr::wrap($data['photos'] ?? []));
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Votre affiche est prête.')->send();
                $livewire->replaceMountedAction('voir', context: ['table' => true, 'recordKey' => (string) $affiche->getKey()]);
            });
    }

    private static function tournoiChoisi(Get $get): ?Tournoi
    {
        return filled($get('rencontre_id'))
            ? Rencontre::query()->with('tournoi')->find($get('rencontre_id'))?->tournoi
            : Tournoi::query()->find($get('tournoi_id'));
    }

    /**
     * @param  callable(Get): ?TypeAffiche  $type
     */
    private static function champModele(callable $type): Select
    {
        /** @var Organisation $organisation */
        $organisation = Filament::getTenant();

        return Select::make('modele_affiche_id')->label('Modèle')->native(false)->allowHtml()->placeholder('Premier modèle du catalogue')
            ->options(fn (Get $get): array => ModeleAffiche::ouverts($organisation, $type($get))->mapWithKeys(fn (ModeleAffiche $modele): array => [
                $modele->id => '<span style="display:flex;align-items:center;gap:.75rem"><img src="'.e((string) Dessin::apercu($modele, Marque::pour($organisation, static::tournoiChoisi($get)))).'" alt="" width="64" height="80" style="border-radius:6px"> '.e($modele->nom).'</span>',
            ])->all());
    }

    /**
     * @param  callable(Get): ?TypeAffiche  $type
     * @return list<TextInput>
     */
    private static function champsTexte(callable $type): array
    {
        return [
            TextInput::make('titre')->label('Titre (facultatif)')->maxLength(48)->placeholder('Le choc de la journée')->visible(fn (Get $get): bool => $type($get) !== null),
            TextInput::make('message')->label('Phrase (facultative)')->maxLength(110)->visible(fn (Get $get): bool => $type($get) !== null),
            TextInput::make('places')->label('Places et tarifs (facultatif)')->maxLength(80)->placeholder('Tribune 1 000 F · Pelouse 500 F')
                ->visible(fn (Get $get): bool => in_array($type($get), [TypeAffiche::Match, TypeAffiche::Tournoi], true)),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function matchs(?TypeAffiche $type): array
    {
        return Rencontre::query()->publies()->with(['equipeDomicile', 'equipeExterieur', 'tournoi'])
            ->when($type === TypeAffiche::Resultat, fn (Builder $query) => $query->comptes()->orderByDesc('date_heure'), fn (Builder $query) => $query->whereNull('score_domicile')->orderByRaw('date_heure is null')->orderBy('date_heure'))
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur', 'poule']))
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('apercu')->label('')->state(fn (Affiche $record): string => static::lien($record, 'portrait').'?v='.$record->updated_at->timestamp)->imageHeight(120)->extraImgAttributes(['loading' => 'lazy']),
                TextColumn::make('type')->label('Affiche')->weight('bold')->wrap()->formatStateUsing(fn (TypeAffiche $state): string => $state->libelle())
                    ->description(fn (Affiche $record): string => collect([$record->rencontre?->affiche() ?? $record->tournoi->nom, $record->jour?->translatedFormat('j F'), $record->poule?->nom])->filter()->implode(' · ')),
                TextColumn::make('created_at')->label('Créée')->since()->visibleFrom('md'),
            ])
            ->recordAction('voir')
            ->recordActions([
                Action::make('voir')->label('Voir et télécharger')->icon(Heroicon::OutlinedArrowDownTray)->iconButton()
                    ->modalHeading(fn (Affiche $record): string => $record->type->libelle())->modalWidth('lg')
                    ->modalContent(fn (Affiche $record) => view('filament.organisateur.affiche', ['affiche' => $record, 'imprimer' => Studio::peutImprimer(Filament::getTenant())]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                ActionGroup::make([
                    Action::make('modifier')->label('Changer le modèle ou les textes')->icon(Heroicon::OutlinedPencilSquare)
                        ->fillForm(fn (Affiche $record): array => $record->only(['modele_affiche_id', 'titre', 'message', 'places']))
                        ->schema(fn (Affiche $record): array => [static::champModele(fn (): TypeAffiche => $record->type), ...static::champsTexte(fn (): TypeAffiche => $record->type)])
                        ->action(function (Affiche $record, array $data): void {
                            Studio::modifier($record, Filament::auth()->user(), $data);
                            Notification::make()->success()->title('Affiche refaite.')->send();
                        }),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('Aucune affiche')
            ->emptyStateDescription('Match, programme, poules, classement : créez votre première affiche.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAffiches::route('/')];
    }
}
