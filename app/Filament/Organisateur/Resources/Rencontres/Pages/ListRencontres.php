<?php

namespace App\Filament\Organisateur\Resources\Rencontres\Pages;

use App\Enums\StatutRencontre;
use App\Filament\Organisateur\Concerns\ProposeAnnonce;
use App\Filament\Organisateur\Resources\Rencontres\RencontreResource;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Tournois\Resultats;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListRencontres extends ListRecords
{
    use ProposeAnnonce;

    protected static string $resource = RencontreResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('programmerEnMasse')
                ->label('Programmer les matchs')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->visible(fn (): bool => RencontreResource::peutProgrammer())
                ->modalHeading('Programmer les matchs à venir')
                ->modalDescription('Les matchs à venir du tournoi reçoivent une date, dans leur ordre (journées de poule), sur les jours, heures et terrains choisis.')
                ->schema([
                    Select::make('tournoi')->label('Tournoi')->required()
                        ->options(fn (): array => Tournoi::query()->whereHas('rencontres', fn ($query) => $query->whereIn('statut', [StatutRencontre::Planifie->value, StatutRencontre::Reporte->value]))
                            ->orderBy('nom')->pluck('nom', 'id')->all()),
                    Toggle::make('dejaDates')->label('Reprogrammer aussi les matchs déjà datés'),
                    ...RencontreResource::champsDeProgrammation(),
                ])
                ->modalSubmitActionLabel('Programmer')
                ->action(function (array $data, Action $action): void {
                    $rencontres = Rencontre::query()->where('tournoi_id', $data['tournoi'])
                        ->whereIn('statut', [StatutRencontre::Planifie->value, StatutRencontre::Reporte->value])
                        ->when(! ($data['dejaDates'] ?? false), fn ($query) => $query->whereNull('date_heure'))
                        ->get()
                        ->filter(fn (Rencontre $rencontre): bool => Resultats::peutGerer(Filament::auth()->user(), $rencontre));

                    RencontreResource::programmerEnMasse($rencontres, $data, $action);
                }),
        ];
    }
}
