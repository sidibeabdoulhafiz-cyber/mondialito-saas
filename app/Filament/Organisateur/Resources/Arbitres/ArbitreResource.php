<?php

namespace App\Filament\Organisateur\Resources\Arbitres;

use App\Filament\Organisateur\Resources\Arbitres\Pages\ManageArbitres;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Arbitre;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Arbitres de l'organisation, à désigner sur les matchs.
 */
class ArbitreResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Arbitre::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Tournois;

    protected static ?string $navigationParentItem = 'Matchs';

    protected static ?int $navigationSort = 14;

    protected static ?string $modelLabel = 'arbitre';

    protected static ?string $pluralModelLabel = 'arbitres';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('prenom')->label('Prénom')->required()->maxLength(100),
                TextInput::make('nom')->label('Nom')->required()->maxLength(50),
            ]),
            TextInput::make('telephone')->label('Téléphone')->tel()->maxLength(30),
            Toggle::make('est_actif')->label('Disponible pour les matchs')->default(true)
                ->helperText('Un arbitre désactivé n’est plus proposé sur les matchs ; ses matchs passés restent.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('rencontres'))
            ->defaultSort('nom')
            ->columns([
                TextColumn::make('nom')->label('Arbitre')->weight('bold')->searchable(['nom', 'prenom'])
                    ->formatStateUsing(fn (Arbitre $record): string => $record->nomComplet())
                    ->description(fn (Arbitre $record): string => collect([$record->telephone, $record->rencontres_count.' match'.($record->rencontres_count > 1 ? 's' : '')])->filter()->implode(' · ')),
                TextColumn::make('telephone')->label('Téléphone')->placeholder('-')
                    ->url(fn (Arbitre $record): ?string => $record->telephone ? 'tel:'.preg_replace('/[^0-9+]/', '', $record->telephone) : null)
                    ->visibleFrom('md'),
                ToggleColumn::make('est_actif')->label('Actif')
                    ->disabled(fn (Arbitre $record): bool => ! auth()->user()->can('update', $record)),
            ])
            ->filters([
                TernaryFilter::make('est_actif')->label('Disponibles')->default(true),
            ])
            ->recordActions([
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->emptyStateHeading('Aucun arbitre')
            ->emptyStateDescription('Ajoutez les arbitres de vos tournois pour les désigner sur les matchs.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageArbitres::route('/'),
        ];
    }
}
