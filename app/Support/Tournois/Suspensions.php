<?php

namespace App\Support\Tournois;

use App\Enums\StatutRencontre;
use App\Enums\TypeCarton;
use App\Models\Carton;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Rencontre;
use Illuminate\Support\Collection;

/**
 * Suspensions : un joueur exclu (carton rouge ou deuxième jaune) ne joue pas le match suivant de son équipe,
 * dans l'ordre du calendrier du tournoi (numéros des matchs). Annuler le carton lève la suspension.
 */
final class Suspensions
{
    /**
     * Joueurs suspendus pour ce match, avec le match où ils ont été exclus.
     *
     * @return Collection<int, array{joueur: Joueur, origine: Rencontre}>
     */
    public static function pour(Rencontre $rencontre): Collection
    {
        $suspendus = collect();

        foreach ([(int) $rencontre->equipe_domicile_id, (int) $rencontre->equipe_exterieur_id] as $equipeId) {
            $precedent = self::matchPrecedent($rencontre, $equipeId);

            if (! $precedent) {
                continue;
            }

            Carton::query()->with('joueur')
                ->where('rencontre_id', $precedent->id)
                ->where('equipe_id', $equipeId)
                ->whereIn('type', [TypeCarton::Rouge->value, TypeCarton::DeuxiemeJaune->value])
                ->get()
                ->each(fn (Carton $carton) => $suspendus->put((int) $carton->joueur_id, ['joueur' => $carton->joueur, 'origine' => $precedent]));
        }

        return $suspendus;
    }

    /**
     * Prochain match de l'équipe (pas encore terminé) et ses joueurs suspendus pour ce match.
     *
     * @return array{match: ?Rencontre, joueurs: Collection<int, Joueur>}
     */
    public static function auProchainMatch(Equipe $equipe): array
    {
        $prochain = Rencontre::query()
            ->where('tournoi_id', $equipe->tournoi_id)
            ->whereIn('statut', [StatutRencontre::Planifie->value, StatutRencontre::Reporte->value, StatutRencontre::EnCours->value])
            ->where(fn ($query) => $query->where('equipe_domicile_id', $equipe->id)->orWhere('equipe_exterieur_id', $equipe->id))
            ->orderBy('id')
            ->first();

        $joueurs = $prochain
            ? self::pour($prochain)->filter(fn (array $suspension): bool => (int) $suspension['joueur']->equipe_id === (int) $equipe->id)->pluck('joueur')->values()
            : collect();

        return ['match' => $prochain, 'joueurs' => $joueurs];
    }

    /**
     * Le match où le joueur a été exclu, s'il est suspendu pour celui-ci.
     */
    public static function origine(Rencontre $rencontre, int $joueurId): ?Rencontre
    {
        return self::pour($rencontre)->get($joueurId)['origine'] ?? null;
    }

    /**
     * Match précédent de l'équipe dans le tournoi (les matchs annulés ne comptent pas).
     */
    private static function matchPrecedent(Rencontre $rencontre, int $equipeId): ?Rencontre
    {
        return Rencontre::query()
            ->where('tournoi_id', $rencontre->tournoi_id)
            ->where('id', '<', $rencontre->id)
            ->where('statut', '!=', StatutRencontre::Annule->value)
            ->where(fn ($query) => $query->where('equipe_domicile_id', $equipeId)->orWhere('equipe_exterieur_id', $equipeId))
            ->orderByDesc('id')
            ->first();
    }
}
