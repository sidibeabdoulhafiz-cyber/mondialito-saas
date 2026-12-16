<?php

namespace App\Filament\Organisateur\Resources\Equipes\Pages;

use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Equipes\EquipeResource;
use App\Models\Equipe;
use App\Models\Tournoi;
use App\Support\Equipes\ImportEquipes;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListEquipes extends ListRecords
{
    protected static string $resource = EquipeResource::class;

    /** Dossier provisoire des fichiers importés, sur le disque privé. */
    private const DOSSIER_IMPORTS = 'imports/equipes';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importer')->label('Importer (Excel ou CSV)')->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => auth()->user()->can('decider', Equipe::class))
                ->modalDescription('Une ligne par joueur : Équipe, Ville, Téléphone, Prénom, Nom, Poste, Numéro, Date de naissance. Une équipe déjà là (même nom) est complétée. Partez du modèle.')
                ->schema([
                    Select::make('tournoi')->label('Tournoi')->required()->native(false)
                        ->options(fn (): array => Tournoi::query()
                            ->whereNotIn('statut', [StatutTournoi::Termine, StatutTournoi::Annule])
                            ->orderByDesc('date_debut')->pluck('nom', 'id')->all()),
                    FileUpload::make('fichier')->label('Fichier')->required()
                        ->disk('local')->directory(self::DOSSIER_IMPORTS)->visibility('private')
                        ->acceptedFileTypes([
                            'text/csv', 'text/plain', 'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->maxSize(5120)
                        ->helperText('Excel (.xlsx) ou CSV, 5 Mo au plus.'),
                    Toggle::make('inscrire')->label('Inscrire directement les équipes')->default(true)
                        ->helperText('Sinon, elles arrivent « à valider ». Un tournoi complet laisse les suivantes à valider.'),
                ])
                ->modalSubmitActionLabel('Importer')
                ->action(function (array $data, Action $action, ImportEquipes $import): void {
                    $chemin = (string) $data['fichier'];
                    $disque = Storage::disk('local');

                    try {
                        $lignes = $import->lire($disque->path($chemin), pathinfo($chemin, PATHINFO_EXTENSION));
                        $rapport = $import->importer(Tournoi::query()->findOrFail($data['tournoi']), auth()->user(), $lignes, (bool) $data['inscrire']);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                        $action->halt();

                        return;
                    } finally {
                        $disque->delete($chemin);
                    }

                    $titre = $rapport['equipes'].' équipe'.($rapport['equipes'] > 1 ? 's créées' : ' créée').', '
                        .$rapport['joueurs'].' joueur'.($rapport['joueurs'] > 1 ? 's ajoutés' : ' ajouté').'.';

                    Notification::make()
                        ->{$rapport['erreurs'] ? 'warning' : 'success'}()
                        ->title($titre)
                        ->body($rapport['erreurs'] ? count($rapport['erreurs']).' ligne(s) à revoir : '.implode(' ', array_slice($rapport['erreurs'], 0, 8)) : null)
                        ->persistent((bool) $rapport['erreurs'])
                        ->send();
                }),
            Action::make('modele')->label('Modèle à remplir')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn (): bool => auth()->user()->can('decider', Equipe::class))
                ->action(fn (ImportEquipes $import): BinaryFileResponse => response()->download($import->modele(), 'modele-equipes-joueurs.xlsx')->deleteFileAfterSend()),
        ];
    }
}
