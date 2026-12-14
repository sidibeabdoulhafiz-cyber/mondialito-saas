<?php

namespace App\Filament\Equipe\Resources\Equipes\Pages;

use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Resources\Equipes\EquipeResource;
use App\Models\Equipe;
use App\Support\Equipes\Effectif;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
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
            Action::make('entraineur')
                ->label('Entraîneur')
                ->icon(Heroicon::OutlinedUser)
                ->visible(fn (Equipe $record): bool => Effectif::peutGerer(auth()->user(), $record) && Effectif::peutModifier($record))
                ->fillForm(fn (Equipe $record): array => ['entraineur' => $record->entraineur])
                ->schema([
                    TextInput::make('entraineur')->label('Prénom et nom de l’entraîneur')->helperText('Seul son nom est publié.')->maxLength(120),
                ])
                ->action(function (Equipe $record, array $data): void {
                    $record->update(['entraineur' => filled($data['entraineur']) ? trim($data['entraineur']) : null]);
                    Notification::make()->success()->title($record->entraineur ? 'Entraîneur enregistré : '.$record->entraineur.'.' : 'Entraîneur retiré.')->send();
                }),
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
