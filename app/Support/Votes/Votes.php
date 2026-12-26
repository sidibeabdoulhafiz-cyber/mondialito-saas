<?php

namespace App\Support\Votes;

use App\Enums\Fonction;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoteCandidat;
use App\Models\VoteParticipation;
use App\Support\Paiements\Acheteur;
use App\Support\Paiements\Paiements;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Votes (repris de Mondialito Sports : VoteService) : gratuit = une voix par compte, garantie par un index unique
 * en base ; payant = voix achetées, comptées seulement une fois le paiement confirmé.
 */
final class Votes
{
    /**
     * @throws ValidationException
     */
    public static function voter(Vote $vote, VoteCandidat $candidat, User|Acheteur $user, int $voix = 1): VoteParticipation
    {
        if (! $vote->organisation->aLaFonction(Fonction::VotesGratuits)) {
            throw ValidationException::withMessages(['vote' => 'Les votes ne sont pas ouverts dans cette organisation.']);
        }

        if (! $vote->estOuvert()) {
            throw ValidationException::withMessages(['vote' => $vote->etat() === 'a_venir' ? 'Le vote n’est pas encore ouvert.' : 'Le vote est clos.']);
        }

        abort_unless((int) $candidat->vote_id === (int) $vote->id, 404);

        if (! $vote->estGratuit()) {
            return self::acheter($vote, $candidat, Acheteur::de($user), $voix);
        }

        // Une seule voix gratuite par compte : sans compte, on ne vote qu'en payant.
        abort_unless($user instanceof User, 403);

        $participation = new VoteParticipation;
        $participation->forceFill([
            'vote_id' => $vote->id, 'vote_candidat_id' => $candidat->id, 'user_id' => $user->id,
            'voix' => 1, 'statut' => 'comptee', 'cle_gratuite' => $vote->id.':'.$user->id,
        ]);

        try {
            $participation->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['vote' => 'Vous avez déjà voté. Une seule voix par compte.']);
        }

        return $participation;
    }

    /**
     * Voix achetées : en attente jusqu'au paiement confirmé.
     *
     * @throws ValidationException
     */
    private static function acheter(Vote $vote, VoteCandidat $candidat, Acheteur $client, int $voix): VoteParticipation
    {
        if (! $vote->organisation->aLaFonction(Fonction::VotesPayants) || ! Paiements::estOuvert()) {
            throw ValidationException::withMessages(['vote' => 'Le paiement des voix n’est pas ouvert dans cette organisation.']);
        }

        if ($voix < 1 || $voix > $vote->max_voix_par_achat) {
            throw ValidationException::withMessages(['voix' => 'Choisissez entre 1 et '.$vote->max_voix_par_achat.' voix.']);
        }

        return DB::transaction(function () use ($vote, $candidat, $client, $voix): VoteParticipation {
            $participation = new VoteParticipation;
            $participation->forceFill(['vote_id' => $vote->id, 'vote_candidat_id' => $candidat->id, 'voix' => $voix, 'statut' => 'en_attente', ...$client->colonnes()])->save();
            Paiements::demander($participation, 'votes', $voix * $vote->prix_voix, $client);

            return $participation;
        });
    }

    public static function aDejaVote(Vote $vote, ?User $user): ?VoteParticipation
    {
        return $user ? VoteParticipation::query()->with('candidat')->where('cle_gratuite', $vote->id.':'.$user->id)->first() : null;
    }

    /**
     * Candidats avec leurs voix et leur part, du premier au dernier si les résultats se montrent.
     *
     * @return list<array{candidat: VoteCandidat, voix: int, part: int}>
     */
    public static function resultats(Vote $vote): array
    {
        $totaux = $vote->totaux();
        $somme = array_sum($totaux);

        return $vote->candidats()->get()
            ->map(fn (VoteCandidat $candidat): array => ['candidat' => $candidat, 'voix' => $totaux[$candidat->id] ?? 0,
                'part' => $somme > 0 ? (int) round(100 * ($totaux[$candidat->id] ?? 0) / $somme) : 0])
            ->sortByDesc('voix')->values()->all();
    }
}
