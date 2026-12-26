<?php

namespace App\Support\Billetterie;

use App\Enums\Fonction;
use App\Enums\StatutPaiement;
use App\Mail\BilletsEmis;
use App\Models\Billet;
use App\Models\CodeVente;
use App\Models\CommandeBillet;
use App\Models\EmailJournal;
use App\Models\JournalAction;
use App\Models\OffreBillet;
use App\Models\User;
use App\Support\Organisations\Staff;
use App\Support\Paiements\Acheteur;
use App\Support\Paiements\Paiements;
use App\Support\Sms\Sms;
use App\Support\Ventes\Affiliation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Billetterie (reprise de Mondialito Sports : BilletterieService) : la commande réserve les places, les billets sont
 * émis dès le paiement confirmé, ou tout de suite si l'entrée est gratuite.
 */
final class Billetterie
{
    /** Commandes en attente de paiement au plus, par personne et par offre. */
    public const MAX_EN_ATTENTE = 3;

    /**
     * @param  array<int, mixed>  $titulaires  un nom par billet
     *
     * @throws ValidationException
     */
    public static function commander(OffreBillet $offre, User|Acheteur $client, int $quantite, array $titulaires, ?string $code = null, ?string $affilie = null): CommandeBillet
    {
        $client = Acheteur::de($client);

        if (! $offre->organisation->aLaFonction(Fonction::Billetterie)) {
            throw ValidationException::withMessages(['quantite' => 'La billetterie n’est pas ouverte dans cette organisation.']);
        }

        if ($quantite < 1 || $quantite > $offre->max_par_commande) {
            throw ValidationException::withMessages(['quantite' => 'Vous pouvez prendre de 1 à '.$offre->max_par_commande.' billets par commande.']);
        }

        $noms = array_slice(array_map(fn (mixed $nom): string => is_string($nom) ? Str::squish($nom) : '', array_values($titulaires)), 0, $quantite);

        if (count($noms) < $quantite || collect($noms)->contains(fn (string $nom): bool => mb_strlen($nom) < 3 || mb_strlen($nom) > 120)) {
            throw ValidationException::withMessages(['titulaires' => 'Indiquez le nom complet de la personne pour chaque billet.']);
        }

        $commande = DB::transaction(function () use ($offre, $client, $quantite, $noms, $code, $affilie): CommandeBillet {
            $offre = OffreBillet::query()->whereKey($offre->id)->lockForUpdate()->firstOrFail();   // deux acheteurs, une dernière place

            if ($motif = $offre->motifFermee()) {
                throw ValidationException::withMessages(['quantite' => $motif]);
            }

            $restantes = $offre->placesRestantes();

            if ($restantes !== null && $quantite > $restantes) {
                throw ValidationException::withMessages(['quantite' => 'Il ne reste que '.$restantes.' place'.($restantes > 1 ? 's' : '').'.']);
            }

            if ($offre->commandes()->reservantes()->where('statut', 'en_attente')->where($client->condition())->count() >= self::MAX_EN_ATTENTE) {
                throw ValidationException::withMessages(['quantite' => 'Vous avez déjà '.self::MAX_EN_ATTENTE.' commandes en attente pour ces billets : payez-en une ou annulez-la '.($client->compte ? 'dans « Mes billets ».' : 'avec le lien reçu par e-mail.')]);
            }

            $total = $offre->prix * $quantite;
            $codeVente = filled($code) && $total > 0 ? self::code($offre, (string) $code) : null;
            $reduction = $codeVente?->reduction($total) ?? 0;

            $commande = new CommandeBillet;
            $commande->forceFill(['offre_billet_id' => $offre->id, 'quantite' => $quantite, 'montant' => $total - $reduction, 'reduction' => $reduction, 'titulaires' => $noms,
                'code_vente_id' => $codeVente?->id, 'affilie_id' => Affiliation::affilie($affilie, $client)?->id, ...$client->colonnes()])->save();

            return $commande;
        });

        $commande->montant === 0 ? self::emettre($commande) : Paiements::demander($commande, 'billets', $commande->montant, $client);

        return $commande->refresh();
    }

    /**
     * @throws ValidationException
     */
    private static function code(OffreBillet $offre, string $saisi): CodeVente
    {
        $code = CodeVente::query()->where('code', CodeVente::normaliser($saisi))->lockForUpdate()->first();

        if ($motif = $code ? $code->motifRefus($offre) : 'Ce code n’existe pas.') {
            throw ValidationException::withMessages(['code' => $motif]);
        }

        return $code;
    }

    /**
     * Crée les billets, une seule fois, puis les envoie par e-mail.
     */
    public static function emettre(CommandeBillet $commande): void
    {
        DB::transaction(function () use ($commande): void {
            if (CommandeBillet::query()->whereKey($commande->id)->where('statut', 'en_attente')->update(['statut' => 'payee']) === 0) {
                return;
            }

            foreach ($commande->titulaires as $titulaire) {
                (new Billet)->forceFill(['commande_billet_id' => $commande->id, 'offre_billet_id' => $commande->offre_billet_id,
                    'numero' => Billet::nouveauNumero(), 'code' => Str::random(40), 'titulaire' => $titulaire])->save();
            }

            DB::afterCommit(fn () => self::envoyer($commande->refresh()));
        });
    }

    /**
     * Un e-mail qui ne part pas ne bloque rien : les billets restent dans « Mes billets ».
     */
    private static function envoyer(CommandeBillet $commande): void
    {
        Sms::envoyer('billets', $commande->client_telephone, $commande->organisation->nom.' - Vos billets sont prets'.(($lien = $commande->lienSansCompte()) ? ' : '.$lien : ', voyez votre e-mail.'));
        $mail = new BilletsEmis($commande->load(['user', 'billets', 'offre.tournoi', 'offre.rencontre']));
        $sujet = $mail->envelope()->subject;
        $email = $commande->emailDuClient();

        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send($mail);
            EmailJournal::envoye($email, $sujet, 'BilletsEmis');
        } catch (Throwable $erreur) {
            report($erreur);
            EmailJournal::echec($email, $sujet, 'BilletsEmis', $erreur);
        }
    }

    /**
     * Contrôle à l'entrée : un billet ne passe qu'une fois, même si deux agents le scannent en même temps.
     *
     * @return array{0: bool, 1: string} [accepté, message]
     */
    public static function valider(Billet $billet, User $agent): array
    {
        abort_unless($billet->organisation->roleDe($agent)?->peutControler() ?? false, 403);

        $pris = Billet::query()->whereKey($billet->id)->where('statut', 'valide')->update(['statut' => 'utilise', 'utilise_at' => now(), 'controle_par' => $agent->id]);
        $billet->refresh();

        return match (true) {
            $pris === 1 => [true, 'Entrée validée pour '.$billet->titulaire.'.'],
            $billet->statut === 'annule' => [false, 'Billet annulé : entrée refusée.'],
            default => [false, 'Billet déjà utilisé le '.$billet->utilise_at?->translatedFormat('j F à H\hi').'.'],
        };
    }

    /**
     * L'organisation annule une commande : ses billets ne passent plus et ses places se libèrent. Le remboursement se
     * fait hors du site ; on le note pour que le registre reste juste.
     *
     * @throws ValidationException
     */
    public static function annuler(CommandeBillet $commande, User $par, bool $rembourse): void
    {
        abort_unless(Staff::peutGerer($par, $commande->organisation), 403);
        $paiement = $commande->paiements()->latest('id')->first();

        if ($paiement) {
            Paiements::verifier($paiement);   // le client vient peut-être de payer

            if ($paiement->statut === StatutPaiement::EnVerification) {
                throw ValidationException::withMessages(['commande' => 'Le client a envoyé un reçu Wave : validez-le ou refusez-le d’abord dans « Paiements ».']);
            }
        }

        DB::transaction(function () use ($commande, $par, $paiement, $rembourse): void {
            CommandeBillet::query()->whereKey($commande->id)->lockForUpdate()->first();

            if ($commande->refresh()->statut === 'annulee') {
                throw ValidationException::withMessages(['commande' => 'Cette commande est déjà annulée.']);
            }

            // Annuler d'abord, puis compter : un billet scanné au même instant fait tout revenir en arrière.
            $commande->billets()->where('statut', 'valide')->update(['statut' => 'annule']);

            if ($commande->billets()->where('statut', 'utilise')->exists()) {
                throw ValidationException::withMessages(['commande' => 'Un billet de cette commande a déjà servi à l’entrée : elle ne peut plus être annulée.']);
            }

            $commande->forceFill(['statut' => 'annulee'])->save();
            JournalAction::noter((int) $commande->organisation_id, 'billetterie', 'Commande annulée : '.$commande->libellePaiement(), $commande->user);

            if ($paiement?->attendLeClient()) {
                $paiement->forceFill(['statut' => StatutPaiement::Annule])->save();
            } elseif ($paiement && $rembourse) {
                Paiements::noterRemboursement($paiement, $par);
            }
        });
    }
}
