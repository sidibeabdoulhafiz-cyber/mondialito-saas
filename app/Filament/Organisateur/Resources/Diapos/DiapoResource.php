<?php

namespace App\Filament\Organisateur\Resources\Diapos;

use App\Enums\Fonction;
use App\Filament\Organisateur\Resources\Diapos\Pages\ManageDiapos;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Diapo;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Organisations\Staff;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Carrousels du site (repris de Mondialito Sports) : celui de la page d'accueil et celui de chaque tournoi.
 */
class DiapoResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Diapo::class;

    protected static ?string $slug = 'carrousel';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $navigationLabel = 'Carrousel du site';

    protected static ?string $modelLabel = 'diapositive';

    protected static ?int $navigationSort = 55;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && Staff::peutGerer(Filament::auth()->user(), $organisation) && $organisation->aLaFonction(Fonction::PagePublique);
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
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('tournoi_id')->label('Où l’afficher ?')->placeholder('Page d’accueil du site')->live()->native(false)
                ->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all())
                ->afterStateUpdated(fn (Set $set) => $set('rencontre_id', null)),
            Select::make('rencontre_id')->label('Match à mettre en avant (facultatif)')->placeholder('Aucun : annonce libre')->searchable()
                ->visible(fn (Get $get): bool => filled($get('tournoi_id')))
                ->helperText('Équipes, score, date et lien s’affichent tout seuls.')
                ->options(fn (Get $get): array => Rencontre::query()->where('tournoi_id', $get('tournoi_id'))->with(['equipeDomicile', 'equipeExterieur'])->reorder()->orderByDesc('date_heure')->get()
                    ->mapWithKeys(fn (Rencontre $match): array => [$match->id => $match->affiche().($match->score() ? ' ('.$match->score().')' : '').($match->date_heure ? ' · '.$match->date_heure->format('d/m H:i') : '')])->all()),
            TextInput::make('titre')->maxLength(120)->columnSpanFull()
                ->required(fn (Get $get): bool => blank($get('rencontre_id')))
                ->placeholder(fn (Get $get): ?string => filled($get('rencontre_id')) ? 'Vide : seulement les deux équipes' : null),
            TextInput::make('sous_titre')->label('Sous-titre')->maxLength(160)->columnSpanFull(),
            TextInput::make('lien')->label('Lien (facultatif)')->url()->maxLength(500)->placeholder('https://…'),
            Toggle::make('est_active')->label('Affichée')->default(true)->inline(false),
            ChampImage::paysage('image', 'carrousel')->label('Image')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('ordre')->defaultSort('ordre')
            ->modifyQueryUsing(fn ($query) => $query->with(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur']))
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->imageHeight(48)->imageWidth(86)->visibleFrom('md'),
                TextColumn::make('titre')->weight('bold')->wrap()->state(fn (Diapo $record): string => $record->titre ?: ($record->rencontre?->affiche() ?? '-'))
                    ->description(fn (Diapo $record): string => $record->tournoi?->nom ?? 'Page d’accueil'),
                ToggleColumn::make('est_active')->label('Affichée'),
            ])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()])
            ->emptyStateHeading('Carrousel automatique')
            ->emptyStateDescription('Sans diapositive, l’accueil montre vos actualités à la une, et chaque tournoi montre seul ses matchs en direct, ses résultats et ses prochains matchs.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageDiapos::route('/')];
    }
}
