<?php

namespace App\Events;

use App\Enums\StatutRencontre;
use App\Models\Rencontre;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Score en direct (cahier des charges) : envoyé à l'espace public dès qu'un match publié change
 * (score, tirs au but, statut, forfait, horaire). Seules les données déjà publiques partent.
 */
class RencontreMiseAJour implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** Colonnes dont le changement se diffuse. */
    public const COLONNES = ['score_domicile', 'score_exterieur', 'tab_domicile', 'tab_exterieur', 'statut', 'forfait',
        'forfait_vainqueur_id', 'vainqueur_designe_id', 'date_heure', 'terrain', 'est_publie'];

    public function __construct(public Rencontre $rencontre) {}

    public static function canal(int $tournoiId): string
    {
        return 'tournoi.'.$tournoiId;
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel(self::canal((int) $this->rencontre->tournoi_id))];
    }

    public function broadcastAs(): string
    {
        return 'rencontre.mise-a-jour';
    }

    /**
     * @return array{rencontre: string, score: string, etat: string, en_direct: bool}
     */
    public function broadcastWith(): array
    {
        $rencontre = $this->rencontre;

        return [
            'rencontre' => (string) $rencontre->ulid,
            'score' => $rencontre->score() ?? 'contre',
            'etat' => $rencontre->texteForfait() ?? $rencontre->statut->getLabel(),
            'en_direct' => $rencontre->statut === StatutRencontre::EnCours,
        ];
    }

    /**
     * Diffuse si le match est public et qu'une colonne visible a changé. Une panne du serveur de direct ne doit
     * jamais empêcher d'enregistrer un score : l'erreur est seulement signalée. L'envoi attend la fin de la
     * transaction, pour ne jamais annoncer un score qui serait annulé.
     */
    public static function siNecessaire(Rencontre $rencontre): void
    {
        if (! $rencontre->est_publie || ! $rencontre->wasChanged(self::COLONNES)) {
            return;
        }

        if (! ($rencontre->tournoi?->statut->estPublic() ?? false)) {
            return;
        }

        DB::afterCommit(fn () => rescue(fn () => event(new self($rencontre)), report: true));
    }
}
