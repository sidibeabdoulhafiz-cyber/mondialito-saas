<?php

namespace App\Support\Tournois;

use App\Enums\StatutRencontre;
use App\Models\Equipe;
use App\Models\JournalAction;
use App\Models\Reclamation;
use App\Models\Rencontre;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Réclamations : le président d'une des deux équipes conteste un match terminé, une seule fois par match ; un
 * administrateur répond. Accepter ne change pas le résultat : l'administrateur le corrige ensuite sur le match.
 */
final class Reclamations
{
    /**
     * Matchs terminés des équipes de ce président, sur lesquels il n'a pas encore réclamé.
     *
     * @return Collection<int, Rencontre>
     */
    public static function matchsContestables(User $president): Collection
    {
        $equipes = Equipe::query()->where('president_id', $president->id)->pluck('id');

        return Rencontre::query()->publies()->where('statut', StatutRencontre::Termine)
            ->where(fn (Builder $query) => $query->whereIn('equipe_domicile_id', $equipes)->orWhereIn('equipe_exterieur_id', $equipes))
            ->whereNotIn('id', Reclamation::query()->whereIn('equipe_id', $equipes)->select('rencontre_id'))
            ->with(['equipeDomicile', 'equipeExterieur', 'tournoi'])->orderByDesc('date_heure')->limit(50)->get();
    }

    /**
     * @throws ValidationException
     */
    public static function deposer(User $president, int $rencontreId, string $motif): Reclamation
    {
        $rencontre = self::matchsContestables($president)->find($rencontreId);

        if (! $rencontre) {
            throw ValidationException::withMessages(['rencontre' => 'Ce match ne peut pas être contesté : il doit être terminé, joué par votre équipe et sans réclamation de votre part.']);
        }

        $equipe = Equipe::query()->where('president_id', $president->id)->whereIn('id', [$rencontre->equipe_domicile_id, $rencontre->equipe_exterieur_id])->firstOrFail();
        $reclamation = Reclamation::query()->create(['rencontre_id' => $rencontre->id, 'equipe_id' => $equipe->id, 'user_id' => $president->id, 'motif' => trim($motif)]);
        JournalAction::noter((int) $rencontre->organisation_id, 'reclamation', $equipe->nom.' conteste le match '.$rencontre->numero.' ('.$rencontre->affiche().')');

        return $reclamation;
    }

    /**
     * @throws ValidationException
     */
    public static function repondre(Reclamation $reclamation, User $par, bool $accepter, string $reponse): void
    {
        abort_unless($reclamation->organisation->roleDe($par)?->peutAdministrer() ?? false, 403);

        if ($reclamation->statut !== 'en_attente') {
            throw ValidationException::withMessages(['reclamation' => 'Cette réclamation a déjà reçu une réponse.']);
        }

        $reclamation->forceFill(['statut' => $accepter ? 'acceptee' : 'rejetee', 'reponse' => trim($reponse), 'traitee_par' => $par->id, 'traitee_at' => now()])->save();
        JournalAction::noter((int) $reclamation->organisation_id, 'reclamation', 'Réclamation de '.$reclamation->equipe->nom.' '.mb_strtolower($reclamation->libelleStatut()).' : '.$reclamation->reponse);
    }
}
