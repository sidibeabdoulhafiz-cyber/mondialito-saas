<?php

namespace App\Filament\Plateforme\Resources\Forfaits;

use App\Enums\Fonction;
use App\Enums\TypeAffiche;
use App\Enums\TypeConception;
use App\Filament\Plateforme\Resources\Forfaits\Pages\ManageForfaits;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Forfait;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Forfaits (cahier des charges) : le super-administrateur règle les prix, les limites et les fonctions de chaque
 * forfait, et peut déplacer une fonction d'un forfait à l'autre. Rien de tout cela n'est écrit dans le code.
 */
class ForfaitResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Forfait::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Facturation;

    protected static ?string $modelLabel = 'forfait';

    protected static ?string $pluralModelLabel = 'forfaits';

    protected static ?string $recordTitleAttribute = 'nom';

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('nom')->required()->maxLength(60),
            TextInput::make('slug')->label('Identifiant')->required()->maxLength(40)->alphaDash()->unique(ignoreRecord: true),
            TextInput::make('prix')->label('Prix (F CFA)')->numeric()->minValue(0)->required()->default(0),
            TextInput::make('commission')->label('Commission sur les ventes en ligne (%)')->numeric()->minValue(0)->maxValue(50)->step(0.01)->required()->default(0)
                ->helperText('S’applique aux prochaines ventes ; les ventes passées gardent leur commission.'),
            Select::make('periode')->label('Période')->options(Forfait::PERIODES)->placeholder('Aucune')->native(false),
            TextInput::make('max_tournois_actifs')->label('Tournois actifs à la fois')->numeric()->minValue(1)->placeholder('Illimité'),
            TextInput::make('max_staff')->label('Membres du staff (propriétaire compris)')->numeric()->minValue(1)->placeholder('Illimité'),
            Toggle::make('mention_plateforme')->label('Mention de la plateforme partout')->default(true),
            Toggle::make('par_defaut')->label('Forfait des nouvelles organisations'),
            TextInput::make('ordre')->numeric()->minValue(0)->default(0),
            Toggle::make('mis_en_avant')->label('Mis en avant'),
            Toggle::make('est_visible')->label('Montré aux organisateurs')->default(true),
            TextInput::make('description')->label('Phrase de présentation')->maxLength(255)->columnSpanFull(),
            TagsInput::make('avantages')->label('Avantages affichés')->placeholder('Écrire puis Entrée')->columnSpanFull(),
            Section::make('Affiches automatiques')->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                CheckboxList::make('affiches_types')->label('Affiches ouvertes')->options(TypeAffiche::options())->bulkToggleable()->columns(['default' => 1, 'sm' => 2])->columnSpanFull(),
                TextInput::make('affiches_par_mois')->label('Affiches par mois')->numeric()->integer()->minValue(0)->maxValue(60000)->placeholder('Illimité'),
                TextInput::make('affiches_partenaires')->label('Partenaires par affiche')->numeric()->integer()->minValue(0)->maxValue(24)->default(0)->required(),
                Toggle::make('affiches_impression')->label('Fichier A4 pour l’imprimeur'),
            ]),
            Section::make('Conceptions faites par l’équipe')->description('Nombre par tournoi. Vide : illimité. 0 : non compris. L’impression n’est jamais comprise.')
                ->columns(['default' => 1, 'sm' => 2])->columnSpanFull()
                ->schema(array_map(fn (TypeConception $type): TextInput => TextInput::make('conceptions.'.$type->value)->label($type->libelle())->numeric()->integer()->minValue(0)->placeholder('Illimité')->default(0), TypeConception::cases())),
            CheckboxList::make('fonctions')->label('Fonctions comprises')->options(Fonction::options())->required()
                ->bulkToggleable()->columns(['default' => 1, 'md' => 2])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->addSelect(['organisations_count' => DB::table('organisations')->selectRaw('count(*)')
                ->whereColumn('organisations.forfait_id', 'forfaits.id')]))
            ->defaultSort('ordre')
            ->columns([
                TextColumn::make('nom')->weight('bold')
                    ->description(fn (Forfait $record): string => $record->prixAffiche().($record->par_defaut ? ' · par défaut' : '')),
                TextColumn::make('fonctions')->label('Fonctions')
                    ->state(fn (Forfait $record): string => count($record->fonctions ?? []).' / '.count(Fonction::cases())),
                TextColumn::make('limites')->label('Limites')->visibleFrom('md')
                    ->state(fn (Forfait $record): string => ($record->max_tournois_actifs ? $record->max_tournois_actifs.' tournoi(s) actif(s)' : 'Tournois illimités')
                        .' · '.($record->max_staff ? $record->max_staff.' au staff' : 'staff illimité')),
                TextColumn::make('organisations_count')->label('Organisations')->numeric()->visibleFrom('md'),
            ])
            ->recordActions([EditAction::make()->iconButton()->modalWidth('3xl')])
            ->paginated(false);
    }

    public static function getPages(): array
    {
        return ['index' => ManageForfaits::route('/')];
    }
}
