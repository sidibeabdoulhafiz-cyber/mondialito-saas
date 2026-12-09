<?php

namespace App\Filament\Organisateur\Resources\Tournois;

use App\Enums\ChoixRepechage;
use App\Enums\FormatTournoi;
use App\Enums\StatutTournoi;
use App\Enums\SystemeCroisement;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Organisateur\Resources\Tournois\Pages\CreateTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\EditTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\ListTournois;
use App\Models\Tournoi;
use App\Support\Tournois\FormatDuTableau;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class TournoiResource extends Resource
{
    protected static ?string $model = Tournoi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static ?string $modelLabel = 'tournoi';

    protected static ?string $pluralModelLabel = 'tournois';

    protected static ?string $recordTitleAttribute = 'nom';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Présentation')->schema([
                TextInput::make('nom')->label('Nom du tournoi')->required()->maxLength(120),
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('lieu')->label('Lieu')->maxLength(120),
                    TextInput::make('numero_edition')->label('Édition n°')->integer()->minValue(1)->maxValue(999),
                    DatePicker::make('date_debut')->label('Date de début')->native(false)->displayFormat('d/m/Y'),
                    DatePicker::make('date_fin')->label('Date de fin')->native(false)->displayFormat('d/m/Y')
                        ->afterOrEqual('date_debut')
                        ->validationMessages(['after_or_equal' => 'La date de fin doit suivre la date de début.']),
                ]),
                Textarea::make('description')->label('Présentation')->rows(3)->maxLength(2000),
            ]),

            Section::make('Format de la compétition')
                ->description(fn (?Tournoi $record): string => $record !== null && ! $record->statut->formatModifiable()
                    ? 'Figé depuis l\'ouverture des inscriptions.'
                    : 'À fixer avant l\'ouverture des inscriptions : il ne pourra plus changer ensuite.')
                ->disabled(fn (?Tournoi $record): bool => $record !== null && ! $record->statut->formatModifiable())
                ->schema([
                    Radio::make('format')->label('Format')
                        ->options(FormatTournoi::class)
                        ->default(FormatTournoi::PoulesEtPhaseFinale)
                        ->required()
                        ->live(),
                    Grid::make(['default' => 1, 'sm' => 3])->schema([
                        TextInput::make('max_equipes')->label('Nombre d\'équipes')
                            ->integer()->required()->minValue(2)->maxValue(FormatDuTableau::MAX_EQUIPES)->default(16)
                            ->live(onBlur: true),
                        TextInput::make('equipes_par_poule')->label('Équipes par poule')
                            ->integer()->minValue(3)->maxValue(16)->default(4)
                            ->required(fn (Get $get): bool => static::aDesPoules($get))
                            ->visible(fn (Get $get): bool => static::aDesPoules($get))
                            ->live(onBlur: true),
                        TextInput::make('qualifies_par_poule')->label('Qualifiés par poule')
                            ->integer()->minValue(1)->maxValue(15)->default(2)
                            ->required(fn (Get $get): bool => static::aDesPoules($get))
                            ->visible(fn (Get $get): bool => static::aDesPoules($get))
                            ->live(onBlur: true),
                    ]),
                    Text::make(fn (Get $get): HtmlString => static::resumeDuFormat($get)),
                    Select::make('systeme_croisement')->label('Croisement après les poules')
                        ->options(SystemeCroisement::class)
                        ->helperText(fn (Get $get): ?string => static::enumDe($get('systeme_croisement'), SystemeCroisement::class)?->explication())
                        ->visible(fn (Get $get): bool => static::aDesPoules($get))
                        ->live(),
                    Select::make('choix_repechage')->label('Repêchage pour compléter le tableau')
                        ->options(ChoixRepechage::class)
                        ->helperText(fn (Get $get): ?string => static::enumDe($get('choix_repechage'), ChoixRepechage::class)?->explication())
                        ->visible(fn (Get $get): bool => static::calculer($get)->demandeUnRepechage())
                        ->live(),
                    Toggle::make('petite_finale')->label('Match pour la 3e place'),
                ]),

            Section::make('Inscriptions et licences')
                ->description('Montants en F CFA. Laissez 0 pour la gratuité.')
                ->schema([
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        TextInput::make('montant_inscription')->label('Frais d\'inscription par équipe')->integer()->minValue(0)->default(0)->suffix('F'),
                        TextInput::make('max_joueurs_equipe')->label('Joueurs maximum par équipe')->integer()->minValue(5)->maxValue(60)->default(20),
                        TextInput::make('licences_gratuites')->label('Licences offertes par équipe')->integer()->minValue(0)->maxValue(60)->default(0),
                        TextInput::make('prix_licence')->label('Prix d\'une licence supplémentaire')->integer()->minValue(0)->default(0)->suffix('F'),
                    ]),
                ]),
        ]);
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
                ActionGroup::make(static::actionsDeStatut()),
            ])
            ->emptyStateHeading('Aucun tournoi')
            ->emptyStateDescription('Créez un tournoi : il reste en brouillon, invisible du public, jusqu\'à l\'ouverture des inscriptions.');
    }

    /**
     * @return list<Action>
     */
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
            ->action(function (Tournoi $record) use ($statut): void {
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

    private static function aDesPoules(Get $get): bool
    {
        return static::enumDe($get('format'), FormatTournoi::class)?->aDesPoules() ?? false;
    }

    private static function calculer(Get $get): FormatDuTableau
    {
        return FormatDuTableau::calculer(
            static::enumDe($get('format'), FormatTournoi::class) ?? FormatTournoi::PoulesEtPhaseFinale,
            filled($get('max_equipes')) ? (int) $get('max_equipes') : null,
            filled($get('equipes_par_poule')) ? (int) $get('equipes_par_poule') : null,
            filled($get('qualifies_par_poule')) ? (int) $get('qualifies_par_poule') : null,
        );
    }

    private static function resumeDuFormat(Get $get): HtmlString
    {
        $format = static::calculer($get);

        if (! $format->estValide()) {
            return new HtmlString('<span class="text-danger-600">'.e(implode(' ', $format->erreurs)).'</span>');
        }

        return new HtmlString('<strong>'.e($format->resume()).'</strong>');
    }

    /**
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return T|null
     */
    private static function enumDe(mixed $valeur, string $enum): ?BackedEnum
    {
        if ($valeur instanceof $enum) {
            return $valeur;
        }

        return filled($valeur) ? $enum::tryFrom($valeur) : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTournois::route('/'),
            'create' => CreateTournoi::route('/creer'),
            'edit' => EditTournoi::route('/{record}/modifier'),
        ];
    }
}
