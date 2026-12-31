<?php

namespace App\Filament\Organisateur\Resources\Circuits;

use App\Enums\Fonction;
use App\Filament\Organisateur\Resources\Circuits\Pages\ManageCircuits;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Circuit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Circuits multi-tournois (forfait des grands organisateurs).
 */
class CircuitResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Circuit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Tournois;

    protected static ?string $navigationParentItem = 'Tournois';

    protected static ?string $modelLabel = 'circuit';

    protected static ?int $navigationSort = 57;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return ($organisation?->roleDe(auth()->user())?->peutAdministrer() ?? false) && $organisation->aLaFonction(Fonction::GrandsOrganisateurs);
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
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('nom')->required()->maxLength(120),
            Textarea::make('description')->maxLength(1000)->rows(2),
            Select::make('tournois')->label('Tournois du circuit')->multiple()->preload()->relationship('tournois', 'nom')
                ->helperText('Seuls les tournois terminés comptent dans le classement.'),
            Section::make('Barème')->description('Chaque équipe reçoit les points de sa meilleure place dans chaque tournoi.')->columns(['default' => 2, 'sm' => 3])
                ->schema(collect(Circuit::PLACES)->map(fn (string $libelle, string $place): TextInput => TextInput::make('bareme.'.$place)->label($libelle)
                    ->numeric()->integer()->minValue(0)->maxValue(1000)->required()->default(Circuit::BAREME_PAR_DEFAUT[$place]))->values()->all()),
            Toggle::make('est_publie')->label('Publié sur le site'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nom')->weight('bold')->searchable(),
                TextColumn::make('tournois_count')->label('Tournois')->counts('tournois'),
                ToggleColumn::make('est_publie')->label('Publié'),
            ])
            ->recordActions([
                Action::make('voir')->label('Voir le classement')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')->iconButton()
                    ->visible(fn (Circuit $record): bool => $record->est_publie)
                    ->url(fn (Circuit $record): string => route('organisation.circuit', ['organisation' => $record->organisation->slug, 'circuit' => $record->slug]), shouldOpenInNewTab: true),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->emptyStateHeading('Aucun circuit')
            ->emptyStateDescription('Réunissez plusieurs tournois et suivez le classement général des équipes.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCircuits::route('/')];
    }
}
