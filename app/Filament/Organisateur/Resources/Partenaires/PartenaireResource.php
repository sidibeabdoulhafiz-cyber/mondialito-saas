<?php

namespace App\Filament\Organisateur\Resources\Partenaires;

use App\Filament\Organisateur\Resources\Affiches\AfficheResource;
use App\Filament\Organisateur\Resources\Partenaires\Pages\ManagePartenaires;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Partenaire;
use App\Models\Tournoi;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Partenaires dont le logo se place sur les affiches et sur la page des tournois.
 */
class PartenaireResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Partenaire::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $modelLabel = 'partenaire';

    protected static ?int $navigationSort = 57;

    public static function canViewAny(): bool
    {
        return AfficheResource::canViewAny();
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
        return $schema->components([
            TextInput::make('nom')->required()->maxLength(120),
            Select::make('tournoi_id')->label('Pour quel tournoi ?')->placeholder('Tous les tournois')->native(false)
                ->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all())
                ->helperText('Un partenaire réservé à un tournoi n’apparaît jamais sur les autres.'),
            ChampImage::carre('logo', 'partenaires')->label('Logo')->helperText('PNG sans fond de préférence. Sans logo, son nom est écrit.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('ordre')->reorderable('ordre')
            ->columns([
                ImageColumn::make('logo')->label('')->disk('public')->imageHeight(40),
                TextColumn::make('nom')->weight('bold')->searchable()->wrap(),
                TextColumn::make('tournoi.nom')->label('Tournoi')->placeholder('Tous')->wrap(),
            ])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()])
            ->emptyStateHeading('Aucun partenaire');
    }

    public static function getPages(): array
    {
        return ['index' => ManagePartenaires::route('/')];
    }
}
