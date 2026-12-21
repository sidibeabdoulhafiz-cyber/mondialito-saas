<?php

namespace App\Filament\Organisateur\Resources\Tournois\Pages;

use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use App\Models\Tournoi;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditTournoi extends EditRecord
{
    protected static string $resource = TournoiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('poules')
                ->label('Poules et tirage')
                ->icon(Heroicon::OutlinedSquares2x2)
                ->color('gray')
                ->visible(fn (Tournoi $record): bool => PoulesDuTournoi::canAccess(['record' => $record]))
                ->url(fn (Tournoi $record): string => PoulesDuTournoi::getUrl(['record' => $record])),
            Action::make('phaseFinale')
                ->label('Phase finale')
                ->icon(Heroicon::OutlinedTrophy)
                ->color('gray')
                ->visible(fn (Tournoi $record): bool => PhaseFinaleDuTournoi::canAccess(['record' => $record]) && $record->statut !== StatutTournoi::Brouillon)
                ->url(fn (Tournoi $record): string => PhaseFinaleDuTournoi::getUrl(['record' => $record])),
            Action::make('listeEquipes')
                ->label('Liste des équipes (PDF)')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (Tournoi $record): string => route('tournoi.equipes.pdf', ['organisation' => $record->organisation, 'tournoi' => $record->ulid]), shouldOpenInNewTab: true),
            TournoiResource::actionRappelTirage(),
            ActionGroup::make(TournoiResource::actionsDeStatut())
                ->label('Statut')
                ->button(),
        ];
    }
}
