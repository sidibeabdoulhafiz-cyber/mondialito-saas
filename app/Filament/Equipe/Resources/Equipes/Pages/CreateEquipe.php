<?php

namespace App\Filament\Equipe\Resources\Equipes\Pages;

use App\Enums\StatutEquipe;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Filament\Equipe\Pages\PagePaiement;
use App\Filament\Equipe\Resources\Equipes\EquipeResource;
use App\Models\Tournoi;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Inscription d'une équipe par son président. Le tournoi peut venir de l'adresse (?tournoi=ULID).
 */
class CreateEquipe extends CreateRecord
{
    protected static string $resource = EquipeResource::class;

    protected static ?string $title = 'Inscrire une équipe';

    protected static bool $canCreateAnother = false;

    protected function fillForm(): void
    {
        $tournoi = EquipeResource::tournoisOuverts()->firstWhere('ulid', request()->query('tournoi'));

        $this->form->fill(['tournoi_id' => $tournoi?->getKey()]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $tournoi = Tournoi::query()->findOrFail($data['tournoi_id']);

        try {
            return $tournoi->inscrireUneEquipe(Filament::auth()->user(), $data);
        } catch (RegleTournoiEnfreinte $exception) {
            Storage::disk('public')->delete(array_filter([$data['logo'] ?? null]));   // inscription refusée : son logo ne reste pas
            Notification::make()->danger()->title($exception->getMessage())->send();

            $this->halt();
        }
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Envoyer l’inscription');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return match (true) {
            $this->record->statut === StatutEquipe::ListeAttente => 'Le tournoi est complet : votre équipe est en liste d’attente.',
            $this->record->fraisAPayerEnLigne() => 'Place réservée : payez maintenant les frais d’inscription.',
            default => 'Inscription envoyée : l’organisation va la valider.',
        };
    }

    protected function getRedirectUrl(): string
    {
        return $this->record->fraisAPayerEnLigne()
            ? PagePaiement::urlDe($this->record->demanderLesFrais(Filament::auth()->user()))
            : EquipeResource::getUrl('view', ['record' => $this->record]);
    }
}
