<?php

namespace App\Support\Licences;

use App\Enums\Fonction;
use App\Enums\StatutEquipe;
use App\Mail\LicencesEmises;
use App\Models\CommandeLicence;
use App\Models\EmailJournal;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Licence;
use App\Models\User;
use App\Support\Equipes\Effectif;
use App\Support\Paiements\Paiements;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Licences d'une équipe, vues par son président (repris de Mondialito Sports : LicencesEquipe) : les offertes d'abord,
 * puis celles achetées d'avance (la réserve), enfin l'achat en ligne.
 */
final class VenteLicences
{
    /** Licences au plus dans un achat d'avance. */
    public const MAX_PAR_ACHAT = 50;

    /**
     * Seule une équipe inscrite obtient ses licences. Tournoi fermé : elles sont verrouillées comme l'effectif.
     */
    public static function peutObtenir(Equipe $equipe, ?User $par): bool
    {
        return $equipe->statut === StatutEquipe::Inscrite && Effectif::peutGerer($par, $equipe) && Effectif::peutModifier($equipe, $par)
            && $equipe->organisation->aLaFonction(Fonction::Licences);
    }

    public static function enVente(Equipe $equipe): bool
    {
        return $equipe->tournoi->prix_licence > 0 && $equipe->organisation->aLaFonction(Fonction::PaiementEnLigne) && Paiements::estOuvert();
    }

    /**
     * Licences données tout de suite, offertes puis en réserve (null = sans limite).
     */
    public static function disponibles(Equipe $equipe): ?int
    {
        $offertes = Licence::gratuitesRestantes($equipe, $equipe->tournoi);

        return $offertes === null ? null : $offertes + Licence::reserve($equipe, $equipe->tournoi);
    }

    /**
     * Joueurs dont la licence attend le paiement de ce compte.
     *
     * @return list<int>
     */
    public static function joueursEnAttente(Equipe $equipe, User $client): array
    {
        return self::commandesEnAttente($equipe, $client)->pluck('joueurs')->flatten()->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    /**
     * @return Collection<int, CommandeLicence>
     */
    public static function commandesEnAttente(Equipe $equipe, User $client): Collection
    {
        return CommandeLicence::query()->with('paiements')->where('equipe_id', $equipe->id)->where('user_id', $client->id)->where('statut', 'en_attente')->oldest('id')->get();
    }

    /**
     * Joueurs actifs sans licence, ni commande en attente.
     *
     * @return Collection<int, Joueur>
     */
    public static function joueursSansLicence(Equipe $equipe, User $client): Collection
    {
        return Joueur::query()->where('equipe_id', $equipe->id)->actifs()
            ->whereNotIn('id', Licence::query()->where('tournoi_id', $equipe->tournoi_id)->select('joueur_id'))
            ->whereNotIn('id', self::joueursEnAttente($equipe, $client))
            ->orderBy('nom')->orderBy('prenom')->get();
    }

    /**
     * Une licence pour chacun de ces joueurs : offerte, sinon prise dans la réserve, sinon achetée si $acheter.
     *
     * @param  array<int, int|string>  $joueurIds
     * @return array{creees: Collection<int, Licence>, commande: ?CommandeLicence, sans: int}
     *
     * @throws ValidationException
     */
    public static function obtenir(Equipe $equipe, User $client, array $joueurIds, bool $acheter = true): array
    {
        abort_unless(self::peutObtenir($equipe, $client), 403);
        $acheter = $acheter && self::enVente($equipe);

        $resultat = DB::transaction(function () use ($equipe, $client, $joueurIds, $acheter): array {
            Equipe::query()->whereKey($equipe->id)->lockForUpdate()->first();   // deux clics : une seule commande
            $joueurs = self::joueursSansLicence($equipe, $client)->whereIn('id', array_map('intval', $joueurIds))->values();

            if ($joueurs->isEmpty()) {
                throw ValidationException::withMessages(['joueurs' => 'Tous ces joueurs ont déjà leur licence, ou un paiement en cours.']);
            }

            $disponibles = self::disponibles($equipe) ?? $joueurs->count();
            $aPayer = $joueurs->slice($disponibles);

            if ($acheter && $aPayer->isNotEmpty()) {
                self::verifierLePlafond($equipe, $aPayer->count());
            }

            $creees = $joueurs->take($disponibles)->map(fn (Joueur $joueur): ?Licence => Licence::attribuer($equipe, $equipe->tournoi, $joueur))->filter()->values();

            return [
                'creees' => $creees,
                'commande' => $acheter && $aPayer->isNotEmpty() ? self::commander($equipe, $client, $aPayer->count(), $aPayer->pluck('id')->values()->all()) : null,
                'sans' => $acheter ? 0 : $aPayer->count(),
            ];
        });

        self::envoyer($client, $resultat['creees']);

        return $resultat;
    }

    /**
     * Achat d'avance, même s'il reste des licences offertes : elles vont dans la réserve de l'équipe.
     *
     * @throws ValidationException
     */
    public static function acheter(Equipe $equipe, User $client, int $quantite): CommandeLicence
    {
        abort_unless(self::peutObtenir($equipe, $client), 403);

        if (! self::enVente($equipe)) {
            throw ValidationException::withMessages(['quantite' => 'Les licences supplémentaires ne sont pas en vente pour ce tournoi.']);
        }

        if ($quantite < 1 || $quantite > self::MAX_PAR_ACHAT) {
            throw ValidationException::withMessages(['quantite' => 'Choisissez entre 1 et '.self::MAX_PAR_ACHAT.' licences.']);
        }

        return DB::transaction(function () use ($equipe, $client, $quantite): CommandeLicence {
            Equipe::query()->whereKey($equipe->id)->lockForUpdate()->first();
            self::verifierLePlafond($equipe, $quantite);

            return self::commander($equipe, $client, $quantite, []);
        });
    }

    /**
     * Paiement confirmé : crée les licences, une seule fois. Celles d'un joueur parti ou déjà licencié restent en réserve.
     */
    public static function emettre(CommandeLicence $commande): void
    {
        DB::transaction(function () use ($commande): void {
            if (CommandeLicence::query()->whereKey($commande->id)->where('statut', 'en_attente')->update(['statut' => 'payee']) === 0) {
                return;
            }

            $commande->refresh();
            $equipe = $commande->equipe;

            if (! $equipe) {
                return;
            }

            $creees = Joueur::query()->where('equipe_id', $equipe->id)->actifs()->whereIn('id', $commande->joueurs)
                ->whereNotIn('id', Licence::query()->where('tournoi_id', $commande->tournoi_id)->select('joueur_id'))->get()
                ->map(fn (Joueur $joueur): Licence => Licence::creerPour($equipe, $equipe->tournoi, $joueur->id, estGratuit: false));

            DB::afterCommit(fn () => self::envoyer($commande->user, $creees));
        });
    }

    /**
     * @throws ValidationException
     */
    private static function verifierLePlafond(Equipe $equipe, int $quantite): void
    {
        $restantes = Licence::payantesRestantes($equipe, $equipe->tournoi);

        if ($restantes !== null && $quantite > $restantes) {
            throw ValidationException::withMessages(['quantite' => $restantes > 0
                ? 'Le tournoi autorise encore '.$restantes.' licence'.($restantes > 1 ? 's payantes' : ' payante').' pour votre équipe.'
                : 'Le maximum de licences payantes autorisé pour votre équipe est atteint.']);
        }
    }

    /**
     * @param  list<int>  $joueurIds
     */
    private static function commander(Equipe $equipe, User $client, int $quantite, array $joueurIds): CommandeLicence
    {
        $commande = new CommandeLicence;
        $commande->forceFill(['tournoi_id' => $equipe->tournoi_id, 'equipe_id' => $equipe->id, 'user_id' => $client->id,
            'joueurs' => $joueurIds, 'quantite' => $quantite, 'montant' => $quantite * $equipe->tournoi->prix_licence])->save();
        Paiements::demander($commande, 'licences', $commande->montant, $client);

        return $commande;
    }

    /**
     * QR codes au président. Un e-mail qui ne part pas ne bloque rien : les licences restent dans l'effectif.
     *
     * @param  Collection<int, Licence>  $licences
     */
    private static function envoyer(User $client, Collection $licences): void
    {
        if ($licences->isEmpty()) {
            return;
        }

        $licences->each(fn (Licence $licence) => $licence->load(['joueur', 'equipe', 'tournoi', 'organisation']));
        $mail = new LicencesEmises($licences);
        $sujet = $mail->envelope()->subject;

        try {
            Mail::to($client)->send($mail);
            EmailJournal::envoye($client->email, $sujet, 'LicencesEmises');
        } catch (Throwable $erreur) {
            report($erreur);
            EmailJournal::echec($client->email, $sujet, 'LicencesEmises', $erreur);
        }
    }
}
