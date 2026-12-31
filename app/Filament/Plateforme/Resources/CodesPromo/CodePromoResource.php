<?php

namespace App\Filament\Plateforme\Resources\CodesPromo;

use App\Enums\TypeAvantage;
use App\Filament\Plateforme\Resources\CodesPromo\Pages\ManageCodesPromo;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\CodePromo;
use App\Models\Forfait;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Codes promo, avec la personne ou la structure qui les partage.
 */
class CodePromoResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = CodePromo::class;

    protected static ?string $slug = 'codes-promo';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Facturation;

    protected static ?string $modelLabel = 'code promo';

    protected static ?string $pluralModelLabel = 'codes promo';

    protected static ?int $navigationSort = 23;

    public static function canDelete(Model $record): bool
    {
        // On le désactive : ce qu'il a déjà donné reste expliqué.
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('code')->required()->maxLength(30)->regex('/^[A-Za-z0-9\-]+$/')->unique(ignoreRecord: true)->dehydrateStateUsing(fn (string $state): string => CodePromo::normaliser($state))
                ->validationMessages(['regex' => 'Lettres, chiffres et tirets seulement.']),
            TextInput::make('apporteur')->label('Apporteur (facultatif)')->maxLength(120)->placeholder('Ligue de Yamoussoukro'),
            Select::make('type')->label('Avantage')->options(TypeAvantage::options())->required()->live()->native(false),
            TextInput::make('valeur')->label('Valeur')->numeric()->integer()->minValue(1)->required()->maxValue(fn (Get $get): int => match ($get('type')) {
                'pourcent' => 100, 'mois' => 36, 'conceptions' => 100, default => 10000000
            }),
            Select::make('forfait_id')->label('Seulement pour le forfait')->placeholder('Tous')->options(fn (): array => Forfait::query()->orderBy('ordre')->pluck('nom', 'id')->all())->native(false),
            TextInput::make('max_utilisations')->label('Utilisations au plus')->numeric()->integer()->minValue(1)->placeholder('Illimité'),
            DatePicker::make('debut')->label('Du'),
            DatePicker::make('fin')->label('Au')->afterOrEqual('debut'),
            Toggle::make('est_actif')->label('Actif')->default(true),
            Toggle::make('est_public')->label('Annoncer à tous les organisateurs')->helperText('Dans leurs avantages et sur l’accueil public.'),
            TextInput::make('titre')->label('Titre de l’annonce')->maxLength(120)->placeholder('Offre de rentrée')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->select('codes_promo.*')->addSelect(['utilisations' => DB::table('avantages')->selectRaw('count(*)')->whereColumn('code_promo_id', 'codes_promo.id')]))
            ->columns([
                TextColumn::make('code')->weight('bold')->copyable()->searchable()->description(fn (CodePromo $record): ?string => $record->apporteur),
                TextColumn::make('valeur')->label('Avantage')->wrap()->formatStateUsing(fn (CodePromo $record): string => $record->type->decrire($record->valeur)),
                TextColumn::make('utilisations')->label('Utilisé')->formatStateUsing(fn (CodePromo $record): string => $record->utilisations.($record->max_utilisations ? ' / '.$record->max_utilisations : '')),
                ToggleColumn::make('est_actif')->label('Actif'),
                ToggleColumn::make('est_public')->label('Annoncé'),
            ])
            ->recordActions([EditAction::make()->iconButton()])
            ->emptyStateHeading('Aucun code');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCodesPromo::route('/')];
    }
}
