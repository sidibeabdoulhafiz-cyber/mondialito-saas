<?php

namespace App\Filament\Organisateur\Resources\Ventes\Pages;

use App\Filament\Organisateur\Resources\Ventes\VenteResource;
use App\Support\Paiements\ExportVentes;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListVentes extends ListRecords
{
    protected static string $resource = VenteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exporter')->label('Exporter en Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->tooltip('Avec les filtres choisis')
                ->action(fn () => response()->download(ExportVentes::xlsx($this->getFilteredTableQuery()->reorder()), 'ventes-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend()),
        ];
    }
}
