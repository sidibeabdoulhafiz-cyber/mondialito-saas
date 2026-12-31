<?php

namespace App\Filament\Plateforme\Resources\ModelesAffiche;

use App\Enums\TypeAffiche;
use App\Filament\Plateforme\Resources\ModelesAffiche\Pages\ManageModelesAffiche;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Forfait;
use App\Models\ModeleAffiche;
use App\Support\Affiches\Dessin;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Catalogue de modèles d'affiches, enrichi au fil du temps sans toucher au code.
 */
class ModeleAfficheResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = ModeleAffiche::class;

    protected static ?string $slug = 'modeles-affiches';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Affiches;

    protected static ?string $modelLabel = 'modèle d’affiche';

    protected static ?string $pluralModelLabel = 'modèles d’affiches';

    protected static ?int $navigationSort = 22;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('nom')->required()->maxLength(60),
            Select::make('composition')->label('Mise en page')->options(ModeleAffiche::COMPOSITIONS)->required()->default('officiel')->native(false),
            Select::make('decor')->label('Fond')->options(ModeleAffiche::DECORS)->required()->default('propre')->live()->native(false),
            FileUpload::make('image')->label('Image du graphiste')->disk('public')->directory('modeles-affiches')->visibility('public')->image()
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(8192)->required()->visible(fn (Get $get): bool => $get('decor') === 'image')
                ->helperText('Fond seul, sans texte ni logo, 1080 × 1920 pixels au moins. Gardez 90 pixels calmes sur les bords.'),
            TextInput::make('teinte')->label('Couleur de l’organisateur sur l’image (%)')->numeric()->minValue(0)->maxValue(95)->default(60)->required()->visible(fn (Get $get): bool => $get('decor') === 'image')
                ->helperText('0 : l’image reste telle quelle. 60 : elle prend la couleur du logo.'),
            Toggle::make('est_clair')->label('Fond clair, textes foncés')->helperText('Pour la mise en page Officiel.'),
            Toggle::make('est_actif')->label('Proposé aux organisateurs')->default(true),
            TextInput::make('ordre')->numeric()->minValue(0)->default(0)->required(),
            CheckboxList::make('types')->label('Seulement pour ces affiches')->helperText('Rien de coché : toutes.')->options(TypeAffiche::options())->columns(['default' => 1, 'sm' => 2])->columnSpanFull(),
            CheckboxList::make('forfaits')->label('Seulement pour ces forfaits')->helperText('Rien de coché : tous.')->options(fn (): array => Forfait::query()->orderBy('ordre')->pluck('nom', 'id')->all())->columns(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('ordre')->reorderable('ordre')
            ->columns([
                ImageColumn::make('apercu')->label('')->state(fn (ModeleAffiche $record): ?string => Dessin::apercu($record))->imageHeight(100),
                TextColumn::make('nom')->weight('bold')->description(fn (ModeleAffiche $record): string => ModeleAffiche::COMPOSITIONS[$record->composition].' · '.(ModeleAffiche::DECORS[$record->decor] ?? $record->decor)),
                TextColumn::make('usage')->label('Pour')->wrap()->visibleFrom('md')->state(fn (ModeleAffiche $record): string => blank($record->types) ? 'Toutes les affiches'
                    : collect($record->types)->map(fn (string $type): ?string => TypeAffiche::tryFrom($type)?->libelle())->filter()->implode(', ')),
                TextColumn::make('acces')->label('Forfaits')->visibleFrom('md')->state(fn (ModeleAffiche $record): string => blank($record->forfaits) ? 'Tous' : Forfait::query()->whereKey($record->forfaits)->orderBy('ordre')->pluck('nom')->implode(', ')),
                ToggleColumn::make('est_actif')->label('Proposé'),
            ])
            ->recordActions([EditAction::make()->iconButton(), ReplicateAction::make()->iconButton()->excludeAttributes(['image'])->visible(fn (ModeleAffiche $record): bool => $record->decor !== 'image')->beforeReplicaSaved(fn (ModeleAffiche $replica) => $replica->nom = mb_substr($replica->nom, 0, 52).' (copie)'),
                DeleteAction::make()->iconButton()->modalDescription('Les affiches déjà faites avec ce modèle reprennent le modèle de base.')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageModelesAffiche::route('/')];
    }
}
