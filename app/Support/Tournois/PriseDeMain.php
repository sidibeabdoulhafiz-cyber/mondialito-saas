<?php

namespace App\Support\Tournois;

use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\EvenementRencontre;
use App\Models\Rencontre;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Un seul opérateur à la fois (repris de Mondialito Sports : FeuilleMatchService) : celui qui saisit sur la feuille
 * prend « la main » pour DUREE_MINUTES, renouvelée à chaque action. Tant qu'elle n'est pas rendue ou expirée,
 * personne d'autre ne peut modifier le match ; l'administration peut la reprendre (c'est noté au journal).
 * Sans utilisateur connecté (tâches, console), aucun contrôle.
 */
final class PriseDeMain
{
    public const DUREE_MINUTES = 10;

    /**
     * Qui a la main en ce moment (null si personne ou si elle a expiré).
     */
    public static function operateur(Rencontre $rencontre): ?User
    {
        return $rencontre->operateur_id && $rencontre->operateur_jusqu_au?->isFuture() ? $rencontre->operateur : null;
    }

    /**
     * Refuse si quelqu'un d'autre que l'utilisateur connecté tient le match.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function verifierLibre(Rencontre $rencontre, ?User $user = null): void
    {
        $user ??= auth()->user();
        $operateur = self::operateur($rencontre);

        if ($user && $operateur && ! $operateur->is($user)) {
            throw new RegleTournoiEnfreinte(self::messageOccupe($rencontre));
        }
    }

    /**
     * Prend (ou renouvelle) la main. Avec $reprise, l'administration la reprend à un autre opérateur.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function prendre(Rencontre $rencontre, User $user, bool $reprise = false): void
    {
        DB::transaction(function () use ($rencontre, $user, $reprise): void {
            $actuel = Rencontre::query()->lockForUpdate()->findOrFail($rencontre->id);
            $autre = self::operateur($actuel);
            $autre = $autre && ! $autre->is($user) ? $autre : null;

            if ($autre && ! ($reprise && self::peutReprendre($user, $actuel))) {
                throw new RegleTournoiEnfreinte(self::messageOccupe($actuel));
            }

            $nouvelle = ! $actuel->operateur_id || (int) $actuel->operateur_id !== (int) $user->id || ! $actuel->operateur_jusqu_au?->isFuture();
            $actuel->forceFill(['operateur_id' => $user->id, 'operateur_jusqu_au' => now()->addMinutes(self::DUREE_MINUTES)])->saveQuietly();

            if ($nouvelle) {
                EvenementRencontre::noter($actuel, 'main', ['details' => $autre ? 'Main reprise à '.$autre->name : 'Prise de main'], $user);
            }

            $rencontre->setRawAttributes($actuel->getAttributes(), true);
            $rencontre->unsetRelation('operateur');
        });
    }

    public static function rendre(Rencontre $rencontre, User $user): void
    {
        if ((int) $rencontre->operateur_id !== (int) $user->id) {
            return;
        }

        self::liberer($rencontre);
        EvenementRencontre::noter($rencontre, 'main', ['details' => 'Main rendue'], $user);
    }

    public static function liberer(Rencontre $rencontre): void
    {
        $rencontre->forceFill(['operateur_id' => null, 'operateur_jusqu_au' => null])->saveQuietly();
        $rencontre->unsetRelation('operateur');
    }

    public static function peutReprendre(?User $user, Rencontre $rencontre): bool
    {
        return $user !== null && ($rencontre->tournoi->organisation->roleDe($user)?->peutAdministrer() ?? false);
    }

    public static function messageOccupe(Rencontre $rencontre): string
    {
        $nom = self::operateur($rencontre)?->name ?? 'Un autre opérateur';

        return $nom.' tient la feuille de ce match jusqu’à '.$rencontre->operateur_jusqu_au?->format('H\hi')
            .'. Demandez-lui de rendre la main, ou à l’administration de la reprendre.';
    }
}
