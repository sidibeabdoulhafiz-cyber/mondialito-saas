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
 * Suspensions d'un match :
 * - un joueur exclu (carton rouge ou deuxième jaune) ne joue pas le match suivant de son équipe ;
 * - si le règlement le prévoit, un joueur qui atteint N cartons jaunes cumulés (2N, 3N…) ne joue pas le suivant.
 * L'ordre est celui du calendrier du tournoi (numéros des matchs) ; les matchs annulés ne comptent pas.
 * Annuler le carton lève la suspension.
 */
final class Suspensions
{
    /**
     * Joueurs suspendus pour ce match, avec le match en cause et la raison.
     *
     * @return Collection<int, array{joueur: Joueur, origine: Rencontre, raison: string}>
     */
    public static function pour(Rencontre $rencontre): Collection
    {
        $suspendus = collect();
        $seuil = (int) $rencontre->tournoi->jaunes_avant_suspension;

        foreach ([(int) $rencontre->equipe_domicile_id, (int) $rencontre->equipe_exterieur_id] as $equipeId) {
            $precedent = self::matchPrecedent($rencontre, $equipeId);

            if (! $precedent) {
                continue;
            }

            $cartons = Carton::query()->with('joueur')
                ->where('rencontre_id', $precedent->id)
                ->where('equipe_id', $equipeId)
                ->get();

            $exclus = $cartons->filter(fn (Carton $carton): bool => $carton->type->exclut());

            foreach ($exclus as $carton) {
                $suspendus->put((int) $carton->joueur_id, ['joueur' => $carton->joueur, 'origine' => $precedent,
                    'raison' => 'exclu lors du match '.$precedent->numero]);
            }

            if ($seuil < 1) {
                continue;
            }

            $jaunesDuMatch = $cartons->where('type', TypeCarton::Jaune)->whereNotIn('joueur_id', $exclus->pluck('joueur_id'))->groupBy('joueur_id');

            foreach ($jaunesDuMatch as $joueurId => $jaunes) {
                $total = self::jaunesCumules($precedent, (int) $joueurId);

                if (intdiv($total, $seuil) > intdiv($total - $jaunes->count(), $seuil) && ! $suspendus->has((int) $joueurId)) {
                    $suspendus->put((int) $joueurId, ['joueur' => $jaunes->first()->joueur, 'origine' => $precedent,
                        'raison' => $total.' cartons jaunes cumulés, le dernier au match '.$precedent->numero]);
                }
            }
        }

        return $suspendus;
    }

    /**
     * Jaunes du joueur dans le tournoi jusqu'à ce match inclus, sans ceux des matchs où il a été exclu.
     */
    public static function jaunesCumules(Rencontre $jusquA, int $joueurId): int
    {
        $matchs = Rencontre::query()->where('tournoi_id', $jusquA->tournoi_id)->where('id', '<=', $jusquA->id)
            ->where('statut', '!=', StatutRencontre::Annule->value)->pluck('id');

        $cartons = Carton::query()->where('joueur_id', $joueurId)->whereIn('rencontre_id', $matchs)->get(['rencontre_id', 'type']);
        $matchsExclu = $cartons->filter(fn (Carton $carton): bool => $carton->type->exclut())->pluck('rencontre_id')->all();

        return $cartons->where('type', TypeCarton::Jaune)->whereNotIn('rencontre_id', $matchsExclu)->count();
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
     * La raison de la suspension du joueur pour ce match, s'il est suspendu.
     */
    public static function raison(Rencontre $rencontre, int $joueurId): ?string
    {
        return self::pour($rencontre)->get($joueurId)['raison'] ?? null;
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
