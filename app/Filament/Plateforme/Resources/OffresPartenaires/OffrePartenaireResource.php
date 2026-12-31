<?php

namespace App\Filament\Plateforme\Resources\OffresPartenaires;

use App\Filament\Plateforme\Resources\OffresPartenaires\Pages\ManageOffresPartenaires;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Forfait;
use App\Models\OffrePartenaire;
use App\Models\Organisation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Partenaires de la plateforme et leurs offres aux organisateurs.
 */
class OffrePartenaireResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = OffrePartenaire::class;

    protected static ?string $slug = 'offres-partenaires';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Facturation;

    protected static ?string $modelLabel = 'offre de partenaire';

    protected static ?string $pluralModelLabel = 'offres des partenaires';

    protected static ?string $navigationLabel = 'Partenaires';

    protected static ?int $navigationSort = 24;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('partenaire')->label('Nom du partenaire')->required()->maxLength(120),
            TextInput::make('titre')->label('L’offre en une phrase')->placeholder('10 % sur les jeux de maillots')->required()->maxLength(120),
            ChampImage::carre('logo', 'partenaires-plateforme')->label('Logo')->columnSpanFull(),
            Textarea::make('description')->label('Détails')->maxLength(1000)->rows(3)->columnSpanFull(),
            Textarea::make('conditions')->label('Conditions')->maxLength(1000)->rows(2)->columnSpanFull(),
            TextInput::make('code')->label('Code à donner au partenaire')->maxLength(60)->helperText('Il s’affiche quand l’organisateur prend l’offre.'),
            TextInput::make('lien')->label('Lien')->url()->startsWith(['https://'])->validationMessages(['starts_with' => 'Le lien commence par https://.'])->maxLength(500)->placeholder('https://'),
            Select::make('forfaits')->label('Pour les forfaits')->multiple()->placeholder('Tous')->options(fn (): array => Forfait::query()->orderBy('ordre')->pluck('nom', 'id')->all())->native(false)->columnSpanFull(),
            DatePicker::make('debut')->label('Du'),
            DatePicker::make('fin')->label('Au')->afterOrEqual('debut'),
            Toggle::make('est_active')->label('Active')->default(true),
            Toggle::make('sur_le_site')->label('Montrer le partenaire sur le site public')->helperText('Son logo et son offre, jamais le code.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('ordre')->reorderable('ordre')
            ->modifyQueryUsing(fn ($query) => $query->withCount('organisations'))
            ->columns([
                ImageColumn::make('logo')->label('')->disk('public')->imageHeight(40),
                TextColumn::make('partenaire')->weight('bold')->searchable()->wrap()->description(fn (OffrePartenaire $record): string => $record->titre),
                TextColumn::make('fin')->label('Jusqu’au')->date('d/m/Y')->placeholder('Sans fin'),
                TextColumn::make('organisations_count')->label('En profitent')->alignEnd(),
                ToggleColumn::make('est_active')->label('Active'),
                ToggleColumn::make('sur_le_site')->label('Sur le site')->visibleFrom('lg'),
            ])
            ->recordActions([
                Action::make('beneficiaires')->label('Qui en profite')->icon(Heroicon::OutlinedUsers)->iconButton()->color('gray')
                    ->modalHeading('Organisations qui en profitent')->modalSubmitAction(false)->modalCancelActionLabel('Fermer')
                    ->visible(fn (OffrePartenaire $record): bool => $record->organisations_count > 0)
                    ->schema(fn (OffrePartenaire $record): array => $record->organisations()->orderByPivot('created_at', 'desc')->limit(100)->get()
                        ->map(fn (Organisation $organisation): Text => Text::make($organisation->nom.', le '.$organisation->pivot->created_at->format('d/m/Y')))->all()),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->emptyStateHeading('Aucune offre')->emptyStateDescription('Ajoutez un partenaire : équipementier, imprimeur, fabricant de coupes…');
    }

    public static function getPages(): array
    {
        return ['index' => ManageOffresPartenaires::route('/')];
    }
}
