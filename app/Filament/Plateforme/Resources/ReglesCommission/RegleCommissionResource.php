<?php

namespace App\Filament\Plateforme\Resources\ReglesCommission;

use App\Filament\Plateforme\Resources\ReglesCommission\Pages\ManageReglesCommission;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\RegleCommission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Commissions datées : une règle commencée ne se modifie plus, on y met fin et on en ajoute une autre.
 */
class RegleCommissionResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = RegleCommission::class;

    protected static ?string $slug = 'commissions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPercentBadge;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Facturation;

    protected static ?string $modelLabel = 'règle de commission';

    protected static ?string $pluralModelLabel = 'commissions';

    protected static ?int $navigationSort = 21;

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return $record->debut->isFuture();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('forfait_id')->label('Pour un forfait')->options(fn (): array => Forfait::query()->orderBy('ordre')->pluck('nom', 'id')->all())->native(false)
                ->requiredWithout('organisation_id')->prohibits('organisation_id')
                ->validationMessages(['required_without' => 'Choisissez un forfait ou une organisation.', 'prohibits' => 'Choisissez un forfait ou une organisation, pas les deux.']),
            Select::make('organisation_id')->label('Ou pour une organisation')->options(fn (): array => Organisation::query()->orderBy('nom')->pluck('nom', 'id')->all())->searchable()
                ->helperText('Elle passe avant la règle de son forfait.'),
            TextInput::make('taux')->label('Commission (%)')->numeric()->minValue(0)->maxValue(50)->step(0.01)->required(),
            DatePicker::make('debut')->label('À partir du')->required()->default(today())->minDate(today())->helperText('Les ventes déjà faites gardent leur commission.'),
            DatePicker::make('fin')->label('Jusqu’au (facultatif)')->afterOrEqual('debut'),
            TextInput::make('note')->label('Note interne')->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['forfait', 'organisation']))
            ->defaultSort('debut', 'desc')
            ->columns([
                TextColumn::make('cible')->label('Pour')->state(fn (RegleCommission $record): string => $record->cible())->weight('bold')->wrap()->description(fn (RegleCommission $record): ?string => $record->note),
                TextColumn::make('taux')->formatStateUsing(fn (string $state): string => RegleCommission::pourcent((float) $state))->badge(),
                TextColumn::make('debut')->label('Période')->formatStateUsing(fn (RegleCommission $record): string => 'Du '.$record->debut->format('d/m/Y').($record->fin ? ' au '.$record->fin->format('d/m/Y') : '')),
            ])
            ->recordActions([
                Action::make('terminer')->label('Y mettre fin')->icon(Heroicon::OutlinedStop)->color('warning')
                    ->visible(fn (RegleCommission $record): bool => ! $record->debut->isFuture() && ($record->fin === null || $record->fin->isFuture()))
                    ->requiresConfirmation()->modalDescription('La règle s’applique encore aujourd’hui, puis s’arrête.')
                    ->action(fn (RegleCommission $record) => $record->update(['fin' => today()])),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Aucune règle')
            ->emptyStateDescription('Chaque forfait applique sa propre commission.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageReglesCommission::route('/')];
    }
}
