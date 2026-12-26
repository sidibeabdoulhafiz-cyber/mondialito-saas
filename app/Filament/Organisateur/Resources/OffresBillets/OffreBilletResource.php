<?php

namespace App\Filament\Organisateur\Resources\OffresBillets;

use App\Enums\Fonction;
use App\Filament\Organisateur\Resources\OffresBillets\Pages\CreateOffreBillet;
use App\Filament\Organisateur\Resources\OffresBillets\Pages\EditOffreBillet;
use App\Filament\Organisateur\Resources\OffresBillets\Pages\ListOffresBillets;
use App\Filament\Organisateur\Resources\OffresBillets\RelationManagers\CommandesRelationManager;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Organisations\Staff;
use App\Support\Paiements\Paiements;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Offres de billets d'un tournoi ou d'un match (reprises de Mondialito Sports).
 */
class OffreBilletResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = OffreBillet::class;

    protected static ?string $slug = 'billetterie';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $navigationLabel = 'Billetterie';

    protected static ?string $modelLabel = 'offre de billets';

    protected static ?string $pluralModelLabel = 'offres de billets';

    protected static ?int $navigationSort = 62;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && Staff::peutGerer(auth()->user(), $organisation) && $organisation->aLaFonction(Fonction::Billetterie);
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny() && ! $record->commandes()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Offre')->columns(['default' => 1, 'sm' => 2])->schema([
                Select::make('tournoi_id')->label('Tournoi')->required()->live()->native(false)
                    ->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all())
                    ->disabled(fn (?OffreBillet $record): bool => $record?->commandes()->exists() ?? false)
                    ->afterStateUpdated(fn (Set $set) => $set('rencontre_id', null)),
                Select::make('rencontre_id')->label('Match précis (facultatif)')->placeholder('Tout le tournoi')->searchable()
                    ->options(fn (Get $get): array => Rencontre::query()->where('tournoi_id', $get('tournoi_id') ?? 0)->with(['equipeDomicile', 'equipeExterieur'])->orderBy('date_heure')->get()
                        ->mapWithKeys(fn (Rencontre $match): array => [$match->id => $match->affiche().($match->date_heure ? ' ('.$match->date_heure->format('d/m H:i').')' : '')])->all()),
                TextInput::make('libelle')->label('Nom de l’offre')->required()->maxLength(120)->placeholder('Ex. : Tribune – finale')->columnSpanFull(),
                Textarea::make('description')->maxLength(500)->rows(2)->columnSpanFull(),
            ]),
            Section::make('Image')->description('Affiche ou photo, en haut de la page de l’offre et dans la billetterie.')->schema([
                ChampImage::paysage('image', 'billetterie')->hiddenLabel(),
            ]),
            Section::make('Prix et places')->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('prix')->label('Prix (F CFA)')->integer()->required()->default(0)->minValue(0)->maxValue(1000000)
                    ->rule(fn (): Closure => Paiements::reglePrix())
                    ->helperText(Paiements::estOuvert() ? '0 = entrée gratuite sur réservation. Le client paie exactement ce prix.'
                        : '0 = entrée gratuite sur réservation. Le paiement en ligne n’est pas encore ouvert : une offre payante ne se vend pas pour l’instant.'),
                TextInput::make('quota')->label('Places disponibles')->integer()->minValue(1)->maxValue(100000)->placeholder('Illimité')
                    ->rule(fn (?OffreBillet $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if ($record && filled($value) && (int) $value < $record->placesPrises()) {
                            $fail('Déjà '.$record->placesPrises().' places réservées : on ne peut pas descendre plus bas.');
                        }
                    }),
                TextInput::make('max_par_commande')->label('Maximum par commande')->integer()->required()->default(10)->minValue(1)->maxValue(50),
                DateTimePicker::make('vente_fin_at')->label('Fin de la vente')->seconds(false)->native(false)->displayFormat('d/m/Y H:i'),
                Toggle::make('est_active')->label('Vente ouverte')->default(true),
                Toggle::make('visible_autres_tournois')->label('Proposer aussi sur la page des autres tournois')->default(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur'])
                ->withSum(['commandes as vendus' => fn (Builder $query) => $query->where('statut', 'payee')], 'quantite')
                ->withCount(['billets as entres' => fn (Builder $query) => $query->where('statut', 'utilise')]))
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->imageHeight(40)->imageWidth(64)->visibleFrom('md'),
                TextColumn::make('libelle')->label('Offre')->weight('bold')->searchable()->wrap()
                    ->description(fn (OffreBillet $record): string => $record->rencontre?->affiche() ?? $record->tournoi->nom),
                TextColumn::make('prix')->state(fn (OffreBillet $record): string => $record->prixAffiche()),
                TextColumn::make('vendus')->label('Émis')->state(fn (OffreBillet $record): string => (int) $record->vendus.($record->quota ? ' / '.$record->quota : ''))->alignCenter(),
                TextColumn::make('entres')->label('Entrés')->alignCenter()->visibleFrom('md'),
                TextColumn::make('vente_fin_at')->label('Fin de vente')->dateTime('d/m H:i')->placeholder('-')->visibleFrom('md'),
                ToggleColumn::make('est_active')->label('En vente'),
            ])
            ->recordActions([
                Action::make('page')->label('Page de vente')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->iconButton()->color('gray')
                    ->visible(fn (OffreBillet $record): bool => $record->est_active && $record->tournoi->statut->estPublic())
                    ->url(fn (OffreBillet $record): string => route('organisation.billets', ['organisation' => Filament::getTenant()->slug, 'offre' => $record->ulid]), shouldOpenInNewTab: true),
                EditAction::make()->label('Offre et commandes')->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->emptyStateHeading('Aucune offre de billets')
            ->emptyStateDescription('Créez une offre (ex. : Tribune – finale) : elle apparaît sur la page du tournoi.');
    }

    public static function getRelations(): array
    {
        return [CommandesRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListOffresBillets::route('/'), 'create' => CreateOffreBillet::route('/create'), 'edit' => EditOffreBillet::route('/{record}/edit')];
    }
}
