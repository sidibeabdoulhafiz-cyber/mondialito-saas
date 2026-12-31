<?php

namespace App\Filament\Organisateur\Resources\CodesVente;

use App\Filament\Organisateur\Resources\CodesVente\Pages\ManageCodesVente;
use App\Filament\Organisateur\Resources\OffresBillets\OffreBilletResource;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\CodeVente;
use App\Models\OffreBillet;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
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
use UnitEnum;

/**
 * Codes de réduction d'un organisateur sur ses billets.
 */
class CodeVenteResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = CodeVente::class;

    protected static ?string $slug = 'codes-de-reduction';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $navigationParentItem = 'Billetterie';

    protected static ?string $navigationLabel = 'Codes de réduction';

    protected static ?string $modelLabel = 'code de réduction';

    protected static ?string $pluralModelLabel = 'codes de réduction';

    protected static ?int $navigationSort = 62;

    public static function canViewAny(): bool
    {
        return OffreBilletResource::canViewAny();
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
        return static::canViewAny() && ! $record->commandes()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('code')->required()->minLength(3)->maxLength(30)->regex('/^[A-Za-z0-9\-]+$/')->validationMessages(['regex' => 'Lettres, chiffres et tirets seulement.'])
                ->rule(fn (?CodeVente $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (CodeVente::query()->where('code', CodeVente::normaliser((string) $value))->when($record, fn (Builder $query) => $query->whereKeyNot($record->id))->exists()) {
                        $fail('Vous avez déjà ce code.');
                    }
                }),
            Select::make('offre_billet_id')->label('Pour quels billets ?')->placeholder('Tous vos billets')
                ->options(fn (): array => OffreBillet::query()->with('tournoi')->latest('id')->get()->mapWithKeys(fn (OffreBillet $offre): array => [$offre->id => $offre->libelle.' · '.$offre->tournoi->nom])->all()),
            Select::make('type')->label('Réduction')->options(CodeVente::TYPES)->required()->live()->native(false)->default('pourcent'),
            TextInput::make('valeur')->label('Combien')->integer()->required()->minValue(1)->maxValue(fn (Get $get): int => $get('type') === 'montant' ? 1000000 : 100),
            DatePicker::make('debut')->label('Du'),
            DatePicker::make('fin')->label('Au')->afterOrEqual('debut'),
            TextInput::make('max_utilisations')->label('Commandes au plus')->integer()->minValue(1)->placeholder('Illimité'),
            Toggle::make('est_actif')->label('Ouvert')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('offre')->withCount(['commandes as payees' => fn (Builder $query) => $query->where('statut', 'payee')])
                ->withSum(['commandes as offert' => fn (Builder $query) => $query->where('statut', 'payee')], 'reduction'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->weight('bold')->copyable()->searchable()->description(fn (CodeVente $record): string => $record->valeurAffichee().' · '.($record->offre?->libelle ?? 'tous les billets')),
                TextColumn::make('payees')->label('Commandes')->alignCenter()->formatStateUsing(fn (CodeVente $record): string => $record->payees.($record->max_utilisations ? ' / '.$record->max_utilisations : '')),
                TextColumn::make('offert')->label('Réductions')->numeric(thousandsSeparator: ' ')->suffix(' F')->default(0)->visibleFrom('md'),
                TextColumn::make('fin')->label('Jusqu’au')->date('d/m/Y')->placeholder('Sans fin')->visibleFrom('md'),
                ToggleColumn::make('est_actif')->label('Ouvert'),
            ])
            ->recordActions([EditAction::make()->iconButton(), DeleteAction::make()->iconButton()])
            ->emptyStateHeading('Aucun code');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCodesVente::route('/')];
    }
}
