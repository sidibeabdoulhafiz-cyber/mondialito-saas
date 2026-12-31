<?php

namespace App\Filament\Organisateur\Resources\Distinctions\Pages;

use App\Filament\Organisateur\Resources\Distinctions\DistinctionResource;
use App\Models\Tournoi;
use App\Support\Tournois\Palmares;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageDistinctions extends ManageRecords
{
    protected static string $resource = DistinctionResource::class;

    public function getSubheading(): ?string
    {
        return 'Proposez le palmarès d’un tournoi à partir de ses résultats, complétez-le (meilleur joueur, gardien, fair-play…), puis validez chaque ligne. L’espace public n’affiche que les distinctions validées.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('proposer')->label('Proposer depuis les résultats')->icon(Heroicon::OutlinedSparkles)
                ->visible(fn (): bool => DistinctionResource::peutGerer())
                ->schema([Select::make('tournoi')->label('Tournoi')->required()->native(false)->options(fn (): array => DistinctionResource::tournois())])
                ->action(function (array $data): void {
                    $creees = Palmares::proposer(Tournoi::query()->findOrFail($data['tournoi']));
                    Notification::make()->success()->title($creees ? $creees.' distinction(s) proposée(s) : vérifiez puis validez.' : 'Rien de nouveau à proposer (aucun résultat final, ou déjà proposé).')->send();
                }),
            CreateAction::make()->label('Ajouter une distinction')->color('gray'),
        ];
    }
}
