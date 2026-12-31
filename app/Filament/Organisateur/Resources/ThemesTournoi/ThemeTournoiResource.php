<?php

namespace App\Filament\Organisateur\Resources\ThemesTournoi;

use App\Filament\Organisateur\Resources\Diapos\DiapoResource;
use App\Filament\Organisateur\Resources\ThemesTournoi\Pages\ManageThemesTournoi;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\ThemeTournoi;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Thèmes graphiques des éditions (repris de Mondialito Sports) : images du graphiste. Sans SVG, à la différence de
 * Mondialito Sports : ici plusieurs organisations envoient des fichiers, et un SVG peut contenir un script.
 */
class ThemeTournoiResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = ThemeTournoi::class;

    protected static ?string $slug = 'themes-des-editions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $navigationParentItem = 'Carrousel du site';

    protected static ?string $navigationLabel = 'Thèmes des éditions';

    protected static ?string $modelLabel = 'thème';

    protected static ?int $navigationSort = 56;

    public static function canViewAny(): bool
    {
        return DiapoResource::canViewAny();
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
            TextInput::make('nom')->required()->maxLength(80)->placeholder('Ex. : 10e édition'),
            Section::make('Écussons des équipes')->columns(['default' => 1, 'sm' => 2])->schema([
                ChampImage::carre('cadre_logo', 'themes')->label('Cadre autour des écussons')->helperText('PNG carré sans fond, le trou au centre.'),
                TextInput::make('cadre_marge')->label('Débord du cadre (%)')->integer()->minValue(0)->maxValue(60)->default(18)
                    ->helperText('Augmentez si le cadre cache le logo.'),
            ]),
            Section::make('Entre les équipes')->schema([
                ChampImage::carre('symbole_vs', 'themes')->label('Symbole à la place de « VS »')->helperText('PNG sans fond.'),
            ]),
            Section::make('Haut de la page du tournoi')->columns(['default' => 1, 'sm' => 3])->schema([
                ChampImage::carre('element_tournant', 'themes')->label('Élément qui tourne')->helperText('Rond, de préférence.'),
                ChampImage::carre('decor_gauche', 'themes')->label('Décor à gauche')->helperText('PNG sans fond.'),
                ChampImage::carre('decor_droite', 'themes')->label('Décor à droite')->helperText('PNG sans fond.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('tournois'))
            ->columns([
                ImageColumn::make('cadre_logo')->label('Cadre')->disk('public')->imageHeight(40),
                TextColumn::make('nom')->weight('bold')->searchable()->wrap(),
                TextColumn::make('tournois_count')->label('Tournois')->badge(),
            ])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()])
            ->emptyStateHeading('Aucun thème')
            ->emptyStateDescription('Créez le thème d’une édition avec les images du graphiste, puis choisissez-le dans la fiche du tournoi.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageThemesTournoi::route('/')];
    }
}
