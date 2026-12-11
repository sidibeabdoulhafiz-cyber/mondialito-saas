<?php

namespace App\Filament\Equipe\Resources\Equipes\Pages;

use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Resources\Equipes\EquipeResource;
use App\Models\Equipe;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewEquipe extends ViewRecord
{
    protected static string $resource = EquipeResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->nom;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retirer')
                ->label('Retirer mon inscription')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn (Equipe $record): bool => $record->motifNonAnnulable() === null)
                ->requiresConfirmation()
                ->modalDescription('L’inscription est supprimée : la place et le nom de l’équipe sont libérés. Vous pourrez vous réinscrire tant que le tournoi est ouvert.')
                ->action(function (Equipe $record): void {
                    try {
                        $record->annuler();
                    } catch (RegleTournoiEnfreinte $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Inscription retirée.')->send();
                    $this->redirect(EquipeResource::getUrl('index'));
                }),
        ];
    }
}
