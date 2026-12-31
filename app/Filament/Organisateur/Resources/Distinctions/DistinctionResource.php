<?php

namespace App\Filament\Organisateur\Resources\Distinctions;

use App\Enums\Fonction;
use App\Filament\Organisateur\Resources\Distinctions\Pages\ManageDistinctions;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Distinction;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Tournoi;
use App\Support\Tournois\Palmares;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Palmarès (repris de Mondialito Sports) : distinctions proposées à partir des résultats ou ajoutées à la main,
 * puis validées par l'organisation. Seules les validées apparaissent sur l'espace public.
 */
class DistinctionResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Distinction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Tournois;

    protected static ?string $navigationParentItem = 'Tournois';

    protected static ?int $navigationSort = 13;

    protected static ?string $navigationLabel = 'Palmarès';

    protected static ?string $modelLabel = 'distinction';

    protected static ?string $pluralModelLabel = 'palmarès';

    protected static ?string $slug = 'palmares';

    public static function peutGerer(): bool
    {
        return static::canViewAny() && (Filament::getTenant()?->roleDe(auth()->user())?->peutAdministrer() ?? false);
    }

    /**
     * Tout le staff consulte, si le forfait de l'organisation comprend le palmarès.
     */
    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return ($organisation?->roleDe(auth()->user())?->estStaff() ?? false) && $organisation->aLaFonction(Fonction::Palmares);
    }

    public static function canCreate(): bool
    {
        return static::peutGerer();
    }

    public static function canEdit(Model $record): bool
    {
        return static::peutGerer();
    }

    public static function canDelete(Model $record): bool
    {
        return static::peutGerer();
    }

    /**
     * @return array<int|string, string>
     */
    public static function tournois(): array
    {
        return Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('tournoi_id')->label('Tournoi')->options(fn (): array => static::tournois())->required()->live()->native(false),
            Select::make('type')->label('Distinction')->options(Distinction::TYPES)->required()->live()->native(false),
            TextInput::make('libelle')->label('Intitulé (facultatif)')->maxLength(120)->placeholder('Ex. : Révélation du tournoi')
                ->helperText('Remplace l’intitulé standard. Obligatoire pour « Distinction ».')->required(fn (Get $get): bool => $get('type') === 'autre'),
            Select::make('equipe_id')->label('Équipe')->searchable()
                ->options(fn (Get $get): array => Equipe::query()->where('tournoi_id', $get('tournoi_id'))->orderBy('nom')->pluck('nom', 'id')->all())
                ->required(fn (Get $get): bool => in_array($get('type'), Distinction::D_EQUIPE, true)),
            Select::make('joueur_id')->label('Joueur')->searchable()
                ->options(fn (Get $get): array => Joueur::query()
                    ->whereHas('equipe', fn (Builder $query) => $query->where('tournoi_id', $get('tournoi_id'))->when($get('equipe_id'), fn (Builder $query, $equipe) => $query->whereKey($equipe)))
                    ->with('equipe')->orderBy('nom')->get()->mapWithKeys(fn (Joueur $joueur): array => [$joueur->id => $joueur->nomComplet().' · '.$joueur->equipe?->nom])->all())
                ->visible(fn (Get $get): bool => ! in_array($get('type'), Distinction::D_EQUIPE, true))
                ->required(fn (Get $get): bool => in_array($get('type'), ['meilleur_buteur', 'meilleur_joueur', 'meilleur_gardien'], true)),
            TextInput::make('valeur')->label('Précision (facultatif)')->maxLength(60)->placeholder('Ex. : 7 buts'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tournoi', 'equipe', 'joueur']))
            ->defaultSort('tournoi_id', 'desc')
            ->columns([
                TextColumn::make('type')->label('Distinction')->weight('bold')
                    ->state(fn (Distinction $record): string => $record->intitule())
                    ->description(fn (Distinction $record): string => $record->laureat().($record->valeur ? ' · '.$record->valeur : '')),
                TextColumn::make('tournoi.nom')->label('Tournoi')->visibleFrom('md'),
                TextColumn::make('statut')->label('État')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'validee' ? 'Validée' : 'À valider')
                    ->color(fn (string $state): string => $state === 'validee' ? 'success' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('tournoi_id')->label('Tournoi')->options(fn (): array => static::tournois()),
                SelectFilter::make('statut')->label('État')->options(['proposee' => 'À valider', 'validee' => 'Validée']),
            ])
            ->recordActions([
                Action::make('valider')->label('Valider')->icon(Heroicon::OutlinedCheck)->color('success')->iconButton()
                    ->visible(fn (Distinction $record): bool => $record->statut !== 'validee' && static::peutGerer())
                    ->action(function (Distinction $record): void {
                        Palmares::valider($record, auth()->user());
                        Notification::make()->success()->title('Distinction validée.')->send();
                    }),
                Action::make('devalider')->label('Retirer la validation')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')->iconButton()
                    ->visible(fn (Distinction $record): bool => $record->statut === 'validee' && static::peutGerer())->requiresConfirmation()
                    ->action(fn (Distinction $record) => Palmares::devalider($record, auth()->user())),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->emptyStateHeading('Aucune distinction')
            ->emptyStateDescription('Proposez le palmarès d’un tournoi à partir de ses résultats, ou ajoutez une distinction.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageDistinctions::route('/')];
    }
}
