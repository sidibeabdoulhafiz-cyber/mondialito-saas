<?php

namespace App\Support\Paiements;

use App\Enums\StatutPaiement;
use App\Models\Ecriture;
use App\Models\JournalAction;
use App\Models\Paiement;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Paiements en ligne (repris de Mondialito Sports : PaiementService et SasPay), communs à tous les achats.
 *
 * Règle de sécurité : ni le client ni son navigateur ne valident un paiement. Seule la réponse du prestataire, demandée
 * par le serveur, le passe à « payé ».
 */
final class Paiements
{
    /**
     * Prestataire actif, ou null si le paiement en ligne n'est pas ouvert.
     */
    public static function passerelle(): ?PasserellePaiement
    {
        return PasserelleTest::estAutorisee() ? app(PasserelleTest::class) : null;
    }

    public static function estOuvert(): bool
    {
        return self::passerelle() !== null;
    }

    /**
     * Règle de formulaire d'un prix payé en ligne : gratuit, ou au moins le minimum.
     */
    public static function reglePrix(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ((int) $value > 0 && (int) $value < config('paiements.minimum')) {
                $fail('Le paiement en ligne commence à '.Paiement::francs(config('paiements.minimum')).' : mettez 0 ou au moins ce montant.');
            }
        };
    }

    /**
     * Crée la demande de paiement d'un achat, ou reprend celle qui existe.
     */
    public static function demander(Model&Payable $achat, string $objet, int $montant, User $client): Paiement
    {
        abort_unless(array_key_exists($objet, Paiement::OBJETS) && $montant > 0, 422);

        $existant = Paiement::query()->whereMorphedTo('payable', $achat)->whereIn('statut', [StatutPaiement::EnAttente, StatutPaiement::Valide])->latest('id')->first();

        if ($existant) {
            return $existant;
        }

        $paiement = new Paiement;
        $paiement->forceFill([
            'organisation_id' => $achat->getAttribute('organisation_id'), 'user_id' => $client->id, 'reference' => Paiement::nouvelleReference(),
            'payable_type' => $achat->getMorphClass(), 'payable_id' => $achat->getKey(),
            'objet' => $objet, 'montant' => $montant,
        ])->save();

        return $paiement;
    }

    /**
     * Adresse de la page de paiement du prestataire : celle déjà ouverte si elle attend encore, sinon une nouvelle.
     *
     * @throws ValidationException
     */
    public static function ouvrir(Paiement $paiement, User $client): string
    {
        abort_unless((int) $paiement->user_id === $client->id, 403);
        $passerelle = self::passerelle();

        if (! $passerelle) {
            throw ValidationException::withMessages(['paiement' => 'Le paiement en ligne n’est pas encore ouvert.']);
        }

        self::verifier($paiement);

        if ($paiement->statut !== StatutPaiement::EnAttente) {
            throw ValidationException::withMessages(['paiement' => 'Ce paiement n’attend plus rien : '.mb_strtolower($paiement->statut->getLabel()).'.']);
        }

        if ($motif = $paiement->payable->motifNonPayable()) {
            throw ValidationException::withMessages(['paiement' => $motif]);
        }

        if ($paiement->session_id && $paiement->url_paiement && $paiement->passerelle === $passerelle->nom()) {
            return $paiement->url_paiement;
        }

        try {
            $session = $passerelle->ouvrir($paiement);
        } catch (RuntimeException $erreur) {
            throw ValidationException::withMessages(['paiement' => $erreur->getMessage()]);
        }

        $paiement->forceFill(['passerelle' => $passerelle->nom(), 'est_test' => $passerelle->estTest(), 'session_id' => $session['session'], 'url_paiement' => $session['url']])->save();

        return $session['url'];
    }

    /**
     * Demande l'état du paiement au prestataire et en tire les conséquences. Sans danger si on l'appelle plusieurs fois.
     */
    public static function verifier(Paiement $paiement): Paiement
    {
        $passerelle = self::passerelle();

        if ($paiement->session_id === null || $paiement->statut !== StatutPaiement::EnAttente || $passerelle?->nom() !== $paiement->passerelle) {
            return $paiement;
        }

        $etat = $passerelle->etat($paiement);

        if ($etat['statut'] === 'paye') {
            self::confirmer($paiement, $etat['transaction'] ?? $paiement->session_id, $etat['frais'] ?? 0);
        } elseif ($etat['statut'] === 'echoue') {
            // Page expirée ou paiement refusé : on l'oublie, le client pourra en ouvrir une neuve.
            Paiement::query()->whereKey($paiement->id)->where('statut', StatutPaiement::EnAttente)->update(['session_id' => null, 'url_paiement' => null]);
        }

        return $paiement->refresh();
    }

    /**
     * Paiement confirmé par le prestataire : une seule fois, même si deux réponses arrivent en même temps.
     */
    private static function confirmer(Paiement $paiement, string $transaction, int $frais): void
    {
        DB::transaction(function () use ($paiement, $transaction, $frais): void {
            $pris = Paiement::query()->whereKey($paiement->id)->where('statut', StatutPaiement::EnAttente)
                ->update(['statut' => StatutPaiement::Valide, 'transaction_id' => $transaction, 'paye_at' => now()]);

            if ($pris === 0) {
                return;
            }

            $paiement->refresh();
            Ecriture::vente($paiement, $frais);
            $paiement->payable?->apresPaiementValide($paiement);
        });
    }

    /**
     * Le client renonce à un achat qu'il n'a pas payé. Le prestataire est interrogé d'abord : l'argent est peut-être
     * déjà parti.
     *
     * @throws ValidationException
     */
    public static function annulerParClient(Paiement $paiement, User $client): void
    {
        abort_unless((int) $paiement->user_id === $client->id, 403);
        self::verifier($paiement);

        if ($paiement->statut === StatutPaiement::Valide) {
            throw ValidationException::withMessages(['paiement' => 'Ce paiement est confirmé : contactez l’organisation pour un remboursement.']);
        }

        if ($motif = $paiement->payable->motifNonAnnulable()) {
            throw ValidationException::withMessages(['paiement' => $motif]);
        }

        DB::transaction(function () use ($paiement): void {
            if (Paiement::query()->whereKey($paiement->id)->where('statut', StatutPaiement::EnAttente)->update(['statut' => StatutPaiement::Annule]) === 0) {
                throw ValidationException::withMessages(['paiement' => 'Ce paiement vient de changer : rechargez la page.']);
            }

            $paiement->refresh()->payable->apresAnnulation($paiement);
        });
    }

    /**
     * L'organisation tranche sans attendre le paiement en ligne : la demande se ferme, sauf si l'argent est déjà parti.
     *
     * @return bool vrai si le paiement vient en fait d'être confirmé
     */
    public static function fermer(Paiement $paiement): bool
    {
        self::verifier($paiement);
        Paiement::query()->whereKey($paiement->id)->where('statut', StatutPaiement::EnAttente)->update(['statut' => StatutPaiement::Annule]);

        return $paiement->refresh()->statut === StatutPaiement::Valide;
    }

    /**
     * L'organisation a remboursé le client, hors du site : écriture inverse dans le registre.
     */
    public static function noterRemboursement(Paiement $paiement, User $par): void
    {
        DB::transaction(function () use ($paiement, $par): void {
            if (Paiement::query()->whereKey($paiement->id)->where('statut', StatutPaiement::Valide)->update(['statut' => StatutPaiement::Rembourse]) === 0) {
                return;
            }

            Ecriture::remboursement($paiement->refresh());
            JournalAction::noter((int) $paiement->organisation_id, $paiement->objet === 'inscriptions' ? 'equipe' : 'billetterie', 'Paiement '.$paiement->reference.' noté remboursé ('.$paiement->montantAffiche().')');
            Log::info('Paiement noté remboursé', ['paiement' => $paiement->reference, 'par' => $par->id]);
        });
    }
}
