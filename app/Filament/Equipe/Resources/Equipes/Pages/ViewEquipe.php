<?php

namespace App\Filament\Equipe\Resources\Equipes\Pages;

use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Pages\PagePaiement;
use App\Filament\Equipe\Resources\Equipes\EquipeResource;
use App\Filament\Support\ChampImage;
use App\Models\Equipe;
use App\Support\Equipes\Effectif;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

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
            Action::make('payerLesFrais')
                ->label('Payer les frais d’inscription')
                ->icon(Heroicon::OutlinedCreditCard)
                ->visible(fn (Equipe $record): bool => $record->fraisAPayerEnLigne() && $record->motifNonPayable() === null)
                ->action(fn (Equipe $record) => $this->redirect(PagePaiement::urlDe($record->demanderLesFrais(auth()->user())))),
            Action::make('entraineur')
                ->label('Entraîneur')
                ->icon(Heroicon::OutlinedUser)
                ->visible(fn (Equipe $record): bool => Effectif::peutGerer(auth()->user(), $record) && Effectif::peutModifier($record, auth()->user()))
                ->fillForm(fn (Equipe $record): array => ['entraineur' => $record->entraineur])
                ->schema([
                    TextInput::make('entraineur')->label('Prénom et nom de l’entraîneur')->helperText('Seul son nom est publié.')->maxLength(120),
                ])
                ->action(function (Equipe $record, array $data): void {
                    $record->update(['entraineur' => filled($data['entraineur']) ? trim($data['entraineur']) : null]);
                    Notification::make()->success()->title($record->entraineur ? 'Entraîneur enregistré : '.$record->entraineur.'.' : 'Entraîneur retiré.')->send();
                }),
            Action::make('logo')
                ->label('Logo')
                ->icon(Heroicon::OutlinedPhoto)
                ->visible(fn (Equipe $record): bool => Effectif::peutGerer(auth()->user(), $record) && Effectif::peutModifier($record, auth()->user()))
                ->fillForm(fn (Equipe $record): array => ['logo' => $record->logo])
                ->schema([ChampImage::carre('logo', 'equipes/logos')->label('Logo de l’équipe')])
                ->action(function (Equipe $record, array $data): void {
                    $record->update(['logo' => $data['logo'] ?? null]);
                    Notification::make()->success()->title($record->logo ? 'Logo enregistré.' : 'Logo retiré.')->send();
                }),
            Action::make('demanderModification')
                ->label('Demande exceptionnelle')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('warning')
                ->visible(fn (Equipe $record): bool => Effectif::peutGerer(auth()->user(), $record) && $record->estEnLice()
                    && $record->estVerrouillee() && ! $record->deverrouillage_demande_at)
                ->modalDescription(fn (Equipe $record): string => Effectif::messageVerrou($record))
                ->schema([
                    Textarea::make('motif')->label('Que devez-vous modifier, et pourquoi ?')->required()->minLength(10)->maxLength(500)->rows(3),
                ])
                ->modalSubmitActionLabel('Envoyer la demande')
                ->action(function (Equipe $record, array $data, Action $action): void {
                    try {
                        Effectif::demanderDeverrouillage(auth()->user(), $record, $data['motif']);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                        $action->halt();
                    }

                    Notification::make()->success()->title('Demande envoyée : l’organisation l’étudie et vous répondra ici.')->send();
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
