<?php

namespace App\Filament\Equipe\Resources\Equipes\RelationManagers;

use App\Enums\Fonction;
use App\Enums\StatutEquipe;
use App\Filament\Partage\JoueursDeLEquipe;
use App\Models\Joueur;
use App\Models\Licence;
use App\Support\Equipes\Effectif;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Effectif vu par le président : il ajoute et corrige ses joueurs, demande leur retrait
 * et obtient leurs licences offertes (repris de Mondialito Sports).
 */
class JoueursRelationManager extends JoueursDeLEquipe
{
    protected function actionsDeLEspace(): array
    {
        return [
            Action::make('obtenirLicence')->label('Obtenir la licence')->icon(Heroicon::OutlinedIdentification)->color('success')
                ->visible(fn (Joueur $record): bool => $this->peutObtenir() && $record->est_actif && ! $this->licences()->has($record->id))
                ->action(function (Joueur $record): void {
                    $licence = Licence::attribuer($this->ownerRecord, $this->ownerRecord->tournoi, $record);
                    $this->licencesDuTournoi = null;
                    $licence
                        ? Notification::make()->success()->title('Licence '.$licence->numero_licence.' attribuée à '.$record->nomComplet().'.')->send()
                        : Notification::make()->warning()->title('Plus de licence offerte pour votre équipe : contactez l’organisation.')->send();
                }),
            $this->actionDemanderLeRetrait(),
            $this->actionAnnulerLaDemande(),
        ];
    }

    protected function actionsDEnTete(): array
    {
        return [
            Action::make('obtenirLicences')->label('Licences pour tous')->icon(Heroicon::OutlinedIdentification)->color('gray')
                ->visible(fn (): bool => $this->peutObtenir())
                ->requiresConfirmation()
                ->modalDescription(fn (): string => 'Les joueurs actifs sans licence reçoivent une licence offerte'
                    .(($restantes = Licence::gratuitesRestantes($this->ownerRecord, $this->ownerRecord->tournoi)) !== null ? ', dans la limite de '.$restantes.' restante'.($restantes > 1 ? 's' : '') : '').'.')
                ->action(function (): void {
                    $creees = Licence::offrirAEquipe($this->ownerRecord, $this->ownerRecord->tournoi);
                    $this->licencesDuTournoi = null;
                    $creees
                        ? Notification::make()->success()->title($creees.' licence'.($creees > 1 ? 's attribuées' : ' attribuée').'.')->send()
                        : Notification::make()->warning()->title('Aucune licence attribuée : tous vos joueurs l’ont déjà, ou il n’en reste plus d’offerte.')->send();
                }),
        ];
    }

    /**
     * Seule une équipe inscrite (approuvée) obtient ses licences, par son président.
     */
    /**
     * Tournoi fermé : les licences sont verrouillées comme l'effectif (repris de Mondialito Sports 300a129).
     */
    private function peutObtenir(): bool
    {
        return $this->ownerRecord->statut === StatutEquipe::Inscrite && Effectif::peutGerer(Filament::auth()->user(), $this->ownerRecord)
            && Effectif::peutModifier($this->ownerRecord, Filament::auth()->user())
            && $this->ownerRecord->organisation->aLaFonction(Fonction::Licences);
    }
}
