<?php

namespace App\Filament\Organisateur\Resources\Equipes\RelationManagers;

use App\Filament\Partage\JoueursDeLEquipe;
use App\Models\Joueur;
use App\Support\Equipes\Effectif;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;

/**
 * Effectif vu par l'organisation : elle corrige les joueurs et décide des retraits.
 */
class JoueursRelationManager extends JoueursDeLEquipe
{
    protected function actionsDeLEspace(): array
    {
        $peutDecider = fn (): bool => Effectif::peutGerer(Filament::auth()->user(), $this->ownerRecord);

        return [
            Action::make('accepterRetrait')->label('Accepter le retrait')->icon(Heroicon::OutlinedCheck)->color('danger')
                ->visible(fn (Joueur $record): bool => $record->retrait_demande_at !== null && $peutDecider())
                ->requiresConfirmation()
                ->modalDescription(fn (Joueur $record): string => 'Motif du président : '.$record->retrait_motif)
                ->action(fn (Joueur $record, Action $action) => $this->retirer($record, $action)),
            Action::make('refuserRetrait')->label('Refuser le retrait')->icon(Heroicon::OutlinedXMark)
                ->visible(fn (Joueur $record): bool => $record->retrait_demande_at !== null && $peutDecider())
                ->schema([Textarea::make('reponse')->label('Réponse au président')->rows(3)->maxLength(300)])
                ->action(fn (Joueur $record, array $data, Action $action) => $this->appliquer($action,
                    fn () => Effectif::refuserRetrait($record, $data['reponse'] ?? null), 'Demande de retrait refusée.')),
            Action::make('retirer')->label('Retirer de l’effectif')->icon(Heroicon::OutlinedUserMinus)->color('danger')
                ->visible(fn (Joueur $record): bool => $record->retrait_demande_at === null && $record->est_actif && $peutDecider())
                ->requiresConfirmation()
                ->modalDescription('Un joueur qui a déjà joué (but ou carton) reste dans l’historique : il est seulement désactivé.')
                ->action(fn (Joueur $record, Action $action) => $this->retirer($record, $action)),
        ];
    }

    private function retirer(Joueur $record, Action $action): void
    {
        abort_unless(Effectif::peutGerer(Filament::auth()->user(), $this->ownerRecord), 403);

        $nom = $record->nomComplet();
        $this->appliquer($action, fn () => Effectif::retirer($record), $nom.' est retiré de l’effectif.');
    }
}
