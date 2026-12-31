<?php

namespace App\Filament\Plateforme\Resources\Organisations\RelationManagers;

use App\Models\Ecriture;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VentesRelationManager extends ListeDeLOrganisation
{
    protected static string $relationship = 'ecritures';

    protected static ?string $title = 'Ventes';

    public function table(Table $table): Table
    {
        return $this->liste($table, fn (Builder $query) => $query->with(['paiement' => self::sansFiltre()]))
            ->columns([
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i'),
                TextColumn::make('libelle')->label('Vente')->wrap()->searchable()
                    ->description(fn (Ecriture $record): string => $record->paiement?->reference.($record->est_test ? ' · paiement de test, aucun argent réel' : '')),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state): string => Ecriture::TYPES[$state])
                    ->color(fn (string $state): string => $state === 'vente' ? 'success' : 'warning'),
                self::montant('brut', 'Payé par le client'),
                self::montant('commission', 'Commission'),
                self::montant('net', 'Pour l’organisateur'),
            ])
            ->filters([TernaryFilter::make('est_test')->label('Paiements de test')->placeholder('Tous')->trueLabel('Tests seulement')->falseLabel('Argent réel seulement')])
            ->emptyStateHeading('Aucune vente');
    }

    private static function montant(string $colonne, string $libelle): TextColumn
    {
        return TextColumn::make($colonne)->label($libelle)->numeric(thousandsSeparator: ' ')->suffix(' F')->alignEnd()
            ->summarize(Sum::make()->label('Total')->numeric(thousandsSeparator: ' ')->suffix(' F'));
    }
}
