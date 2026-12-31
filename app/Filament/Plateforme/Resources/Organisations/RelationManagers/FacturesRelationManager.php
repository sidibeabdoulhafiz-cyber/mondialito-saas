<?php

namespace App\Filament\Plateforme\Resources\Organisations\RelationManagers;

use App\Models\Facture;
use App\Models\Paiement;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FacturesRelationManager extends ListeDeLOrganisation
{
    protected static string $relationship = 'factures';

    protected static ?string $title = 'Factures';

    public function table(Table $table): Table
    {
        return $this->liste($table)
            ->recordUrl(fn (Facture $record): string => route('facture', $record->ulid), shouldOpenInNewTab: true)
            ->columns([
                TextColumn::make('numero')->label('Facture')->weight('bold')->description(fn (Facture $record): string => $record->mois->translatedFormat('F Y')),
                TextColumn::make('total')->formatStateUsing(fn (int $state): string => Paiement::francs($state))->alignEnd(),
                TextColumn::make('statut')->badge()->formatStateUsing(fn (Facture $record): string => $record->libelleStatut())->color(fn (Facture $record): string => $record->couleurStatut())
                    ->description(fn (Facture $record): ?string => $record->statut === 'a_payer' ? 'Échéance le '.$record->echeance->format('d/m/Y') : ($record->moyen ?? $record->motif_annulation)),
            ])
            ->emptyStateHeading('Aucune facture');
    }
}
