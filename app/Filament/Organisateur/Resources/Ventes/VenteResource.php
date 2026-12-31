<?php

namespace App\Filament\Organisateur\Resources\Ventes;

use App\Enums\Fonction;
use App\Filament\Organisateur\Resources\Ventes\Pages\ListVentes;
use App\Filament\Support\Rubrique;
use App\Filament\Support\TitresEnFrancais;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Support\Organisations\Staff;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Registre financier des ventes en ligne : lecture seule, chaque ligne est définitive.
 */
class VenteResource extends Resource
{
    use TitresEnFrancais;

    protected static ?string $model = Ecriture::class;

    protected static ?string $slug = 'ventes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Ventes;

    protected static ?string $navigationLabel = 'Registre des ventes';

    protected static ?string $modelLabel = 'écriture';

    protected static ?string $pluralModelLabel = 'registre des ventes';

    protected static ?int $navigationSort = 64;

    public static function canViewAny(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && Staff::peutGerer(auth()->user(), $organisation) && $organisation->aLaFonction(Fonction::Recettes);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('paiement'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i'),
                TextColumn::make('libelle')->label('Vente')->wrap()->searchable()
                    ->description(fn (Ecriture $record): string => $record->paiement->reference.($record->est_test ? ' · paiement de test, aucun argent réel' : '')),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state): string => Ecriture::TYPES[$state])
                    ->color(fn (string $state): string => $state === 'vente' ? 'success' : 'warning'),
                self::montant('brut', 'Payé par le client'),
                self::montant('frais', 'Frais du prestataire')->visibleFrom('md'),
                self::montant('commission', 'Commission')->visibleFrom('md'),
                self::montant('net', 'Pour vous')->weight('bold'),
            ])
            ->filters([
                SelectFilter::make('type')->options(Ecriture::TYPES),
                TernaryFilter::make('est_test')->label('Paiements de test')->placeholder('Tous')->trueLabel('Tests seulement')->falseLabel('Argent réel seulement'),
            ])
            ->emptyStateHeading('Aucune vente')
            ->emptyStateDescription('Chaque vente en ligne s’inscrit ici d’elle-même et ne se modifie plus.');
    }

    private static function montant(string $colonne, string $libelle): TextColumn
    {
        return TextColumn::make($colonne)->label($libelle)->numeric(thousandsSeparator: ' ')->suffix(' F')->alignEnd()
            ->summarize(Sum::make()->label('Total')->numeric(thousandsSeparator: ' ')->suffix(' F'));
    }

    public static function getPages(): array
    {
        return ['index' => ListVentes::route('/')];
    }
}
