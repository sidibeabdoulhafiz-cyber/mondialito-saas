<?php

namespace App\Filament\Organisateur\Resources\Annonces;

use App\Enums\Fonction;
use App\Filament\Organisateur\Resources\Annonces\Pages\ManageAnnonces;
use App\Filament\Support\ChampImage;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Annonce;
use App\Models\Tournoi;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Annonces et sponsors (repris de Mondialito Sports) : encarts des partenaires sur le site public, clics comptés.
 */
class AnnonceResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Annonce::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::PagePublique;

    protected static ?string $navigationParentItem = 'Partenaires';

    protected static ?string $modelLabel = 'annonce';

    protected static ?string $navigationLabel = 'Annonces et sponsors';

    protected static ?int $navigationSort = 58;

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
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('titre')->required()->maxLength(120),
            TextInput::make('annonceur')->maxLength(120)->placeholder('Nom du partenaire'),
            Textarea::make('texte')->maxLength(300)->rows(2)->columnSpanFull(),
            ChampImage::paysage('image', 'annonces')->label('Image')->columnSpanFull(),
            TextInput::make('lien')->url()->maxLength(500)->placeholder('https://…'),
            TextInput::make('libelle_bouton')->label('Texte du bouton')->maxLength(40)->placeholder('Découvrir'),
            CheckboxList::make('emplacements')->options(array_diff_key(Annonce::EMPLACEMENTS, config('app.actualites') ? [] : ['actualites' => '']))->required()->columns(['default' => 1, 'sm' => 3])->columnSpanFull(),
            Select::make('tournoi_id')->label('Seulement sur le tournoi')->placeholder('Tous les tournois')->native(false)
                ->options(fn (): array => Tournoi::query()->orderByDesc('date_debut')->pluck('nom', 'id')->all()),
            DatePicker::make('debut_at')->label('Du')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('fin_at')->label('Au')->native(false)->displayFormat('d/m/Y')->afterOrEqual('debut_at'),
            TextInput::make('ordre')->numeric()->default(0)->minValue(0),
            Toggle::make('est_active')->label('Active')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ordre')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->imageHeight(40)->imageWidth(64)->visibleFrom('md'),
                TextColumn::make('titre')->weight('bold')->searchable()->wrap()->description(fn (Annonce $record): ?string => $record->annonceur),
                TextColumn::make('emplacements')->badge()->formatStateUsing(fn (string $state): string => Annonce::EMPLACEMENTS[$state] ?? $state)->visibleFrom('md'),
                TextColumn::make('periode')->label('Période')->visibleFrom('md')
                    ->state(fn (Annonce $record): string => ($record->debut_at?->format('d/m/Y') ?? '…').' → '.($record->fin_at?->format('d/m/Y') ?? '…')),
                TextColumn::make('clics')->numeric()->alignCenter(),
                ToggleColumn::make('est_active')->label('Active'),
            ])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()])
            ->emptyStateHeading('Aucune annonce')
            ->emptyStateDescription('Mettez en avant vos partenaires et vos événements sur votre site.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAnnonces::route('/')];
    }
}
