<?php

namespace App\Support\Paiements;

use App\Enums\StatutPaiement;
use App\Models\CompteEncaissement;
use App\Models\Ecriture;
use App\Models\JournalAction;
use App\Models\Paiement;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Organisations\Staff;
use App\Support\Ventes\Affiliation;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Paiements en ligne (repris de Mondialito Sports : PaiementService et SasPay), communs à tous les achats.
 *
 * Règle de sécurité : ni le client ni son navigateur ne valident un paiement. Seule la réponse du prestataire, demandée
 * par le serveur, le passe à « payé » ; pour Wave, qui ne répond pas, un administrateur de l'organisation.
 */
final class Paiements
{
    /**
     * Prestataire actif de l'organisation courante, ou null si son paiement en ligne n'est pas ouvert.
     */
    public static function passerelle(): ?PasserellePaiement
    {
        $organisation = app(OrganisationCourante::class)->id();
        $compte = $organisation === null ? null : CompteEncaissement::query()->where('organisation_id', $organisation)->first();

        return self::passerelleNommee($compte?->estPret() ? $compte->moyen : 'test', $compte);
    }

    /**
     * Prestataire qui a ouvert ce paiement, même si l'organisation en a changé depuis.
     */
    private static function passerelleDe(Paiement $paiement): ?PasserellePaiement
    {
        return self::passerelleNommee((string) $paiement->passerelle, CompteEncaissement::query()->where('organisation_id', $paiement->organisation_id)->first());
    }

    private static function passerelleNommee(string $nom, ?CompteEncaissement $compte): ?PasserellePaiement
    {
        return match (true) {
            $nom === 'portefeuille' && PasserellePortefeuille::estAutorisee() => app(PasserellePortefeuille::class),
            $nom === 'test' && PasserelleTest::estAutorisee() => app(PasserelleTest::class),
            $nom === 'saspay' && filled($compte?->saspay_cle) => new PasserelleSasPay($compte),
            $nom === 'wave' && filled($compte?->wave_lien) => new PasserelleWave($compte),
            default => null,
        };
    }

    /**
     * En ligne, une clé d'essai n'ouvre le paiement qu'aux administrateurs de l'organisation : le public ne doit pas
     * obtenir de billets sans payer.
     */
    public static function estOuvert(): bool
    {
        $passerelle = self::passerelle();

        $organisation = app(OrganisationCourante::class)->get();

        return $passerelle !== null && (! $passerelle->estTest() || ! app()->isProduction()
            || ($organisation !== null && Staff::peutGerer(auth()->user(), $organisation)));
    }

    /**
     * Paiement de test : le client choisit lui-même le résultat.
     */
    public static function peutSimuler(Paiement $paiement): bool
    {
        return PasserelleTest::estAutorisee() && $paiement->statut === StatutPaiement::EnAttente && $paiement->session_id !== null
            && self::passerelleDe($paiement) instanceof PasserelleTest;
    }

    public static function simuler(Paiement $paiement, bool $reussi): Paiement
    {
        $passerelle = self::passerelleDe($paiement);
        abort_unless($passerelle instanceof PasserelleTest, 403);
        $passerelle->simuler($paiement, $reussi);

        return self::verifier($paiement);
    }

    /**
     * Un paiement sans compte n'a pas de client connecté : la page qui l'appelle a déjà contrôlé le lien secret.
     */
    private static function controlerLeClient(Paiement $paiement, ?User $client): void
    {
        abort_unless($client ? (int) $paiement->user_id === $client->id : $paiement->user_id === null, 403);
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
    public static function demander(Model&Payable $achat, string $objet, int $montant, User|Acheteur $client): Paiement
    {
        abort_unless(array_key_exists($objet, Paiement::OBJETS) && $montant > 0, 422);

        $existant = Paiement::query()->whereMorphedTo('payable', $achat)->whereIn('statut', [...StatutPaiement::ouverts(), StatutPaiement::Valide])->latest('id')->first();

        if ($existant) {
            return $existant;
        }

        $paiement = new Paiement;
        $paiement->forceFill([
            'organisation_id' => $achat->getAttribute('organisation_id'), 'user_id' => Acheteur::de($client)->compte?->id, 'reference' => Paiement::nouvelleReference(),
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
    public static function ouvrir(Paiement $paiement, ?User $client): string
    {
        self::controlerLeClient($paiement, $client);
        $passerelle = self::estOuvert() ? self::passerelle() : null;

        if (! $passerelle) {
            throw ValidationException::withMessages(['paiement' => 'Le paiement en ligne n’est pas encore ouvert.']);
        }

        self::verifier($paiement);

        if (! $paiement->attendLeClient()) {
            throw ValidationException::withMessages(['paiement' => 'Ce paiement n’attend plus rien : '.mb_strtolower($paiement->statut->getLabel()).'.']);
        }

        if ($motif = $paiement->payable->motifNonPayable()) {
            throw ValidationException::withMessages(['paiement' => $motif]);
        }

        if ($paiement->session_id && $paiement->url_paiement && $paiement->passerelle === $passerelle->nom() && $paiement->est_test === $passerelle->estTest()) {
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
        // Un achat annulé se vérifie encore : le client a pu payer la page restée ouverte.
        if ($paiement->session_id === null || ! in_array($paiement->statut, [...StatutPaiement::aPayer(), StatutPaiement::Annule], true)) {
            return $paiement;
        }

        $passerelle = self::passerelleDe($paiement);

        if (! $passerelle) {
            return $paiement;
        }

        $etat = $passerelle->etat($paiement);

        if ($etat['statut'] === 'paye') {
            self::confirmer($paiement, $etat['transaction'] ?? $paiement->session_id, $etat['frais'] ?? 0);
        } elseif ($etat['statut'] === 'echoue') {
            // Page expirée ou paiement refusé : on l'oublie, le client pourra en ouvrir une neuve.
            Paiement::query()->whereKey($paiement->id)->whereNotIn('statut', [StatutPaiement::Valide, StatutPaiement::Rembourse])->update(['session_id' => null, 'url_paiement' => null]);
        }

        return $paiement->refresh();
    }

    /**
     * Paiement confirmé : une seule fois, même si deux réponses arrivent en même temps. Arrivé après l'annulation de
     * l'achat, l'argent entre au registre mais rien n'est délivré : l'organisation le rembourse.
     *
     * @param  array<string, mixed>  $details
     */
    private static function confirmer(Paiement $paiement, string $transaction, int $frais, array $details = []): void
    {
        $pris = DB::transaction(function () use ($paiement, $transaction, $frais, $details): bool {
            $actuel = Paiement::query()->whereKey($paiement->id)->lockForUpdate()->firstOrFail();
            $tardif = $actuel->statut === StatutPaiement::Annule;

            // La condition est reposée dans la mise à jour : SQLite n'a pas de verrou de ligne.
            if (Paiement::query()->whereKey($paiement->id)->whereIn('statut', [...StatutPaiement::ouverts(), StatutPaiement::Annule])
                ->update(['statut' => StatutPaiement::Valide, 'transaction_id' => $transaction, 'paye_at' => now(), 'est_tardif' => $tardif, ...$details]) === 0) {
                return false;
            }

            $paiement->refresh();
            Ecriture::vente($paiement, $frais);

            if ($tardif) {
                JournalAction::noter((int) $paiement->organisation_id, 'paiement', 'Paiement '.$paiement->reference.' reçu après l’annulation de l’achat : à rembourser ('.$paiement->montantAffiche().')', $paiement->user);
            } else {
                $paiement->payable?->apresPaiementValide($paiement);
            }

            return true;
        });

        if ($pris) {
            $paiement->est_tardif ? Prevenir::argentTardif($paiement) : Prevenir::paiementConfirme($paiement);
        }
    }

    /**
     * Le client envoie le reçu de son paiement Wave (repris de Mondialito Sports) : montant exact, numéro de transaction
     * et image jamais vus dans l'organisation. Rien n'est validé ici.
     *
     * @throws ValidationException
     */
    public static function envoyerRecu(Paiement $paiement, ?User $client, int $montant, string $transaction, UploadedFile $capture, ?string $telephone = null, ?CarbonInterface $recuLe = null): void
    {
        self::controlerLeClient($paiement, $client);
        $cle = 'recu-wave:'.($client?->id ?? 'achat-'.$paiement->id);

        if (RateLimiter::tooManyAttempts($cle, 6)) {
            throw ValidationException::withMessages(['transaction' => 'Trop d’envois. Réessayez dans une minute.']);
        }

        RateLimiter::hit($cle, 60);
        $image = @getimagesize($capture->getRealPath());

        if (! $image || ! in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['capture' => 'Ce fichier n’est pas une image lisible. Refaites une capture d’écran du reçu.']);
        }

        if ($montant !== $paiement->montant) {
            throw ValidationException::withMessages(['montant' => 'Le reçu indique '.Paiement::francs($montant).' mais le montant à payer est de '.$paiement->montantAffiche().'.']);
        }

        $transaction = strtoupper((string) preg_replace('/[^A-Za-z0-9_\-]/', '', $transaction));
        $empreinte = (string) hash_file('sha256', $capture->getRealPath());
        $autres = fn () => Paiement::query()->where('organisation_id', $paiement->organisation_id)->whereKeyNot($paiement->id);

        if (strlen($transaction) < 6 || strlen($transaction) > 64) {
            throw ValidationException::withMessages(['transaction' => 'Recopiez le numéro de transaction indiqué sur le reçu.']);
        }

        if ($autres()->where('passerelle', 'wave')->where('transaction_id', $transaction)->exists()) {
            throw ValidationException::withMessages(['transaction' => 'Ce numéro de transaction a déjà été utilisé.']);
        }

        if ($autres()->where('capture_empreinte', $empreinte)->whereIn('statut', [StatutPaiement::EnVerification, StatutPaiement::Valide, StatutPaiement::Rembourse])->exists()) {
            throw ValidationException::withMessages(['capture' => 'Cette image a déjà été envoyée pour un autre paiement.']);
        }

        $alertes = array_filter([
            min($image[0], $image[1]) < 200 ? 'Image très petite.' : null,
            $recuLe && ($recuLe->isBefore($paiement->created_at->copy()->subHours(2)) || $recuLe->isAfter(now()->addHours(2))) ? 'Date du reçu éloignée de la commande.' : null,
        ]);
        $chemin = $capture->store('recus-wave', 'local');   // jamais public
        $ancienne = $paiement->capture;

        $pris = Paiement::query()->whereKey($paiement->id)->whereIn('statut', StatutPaiement::aPayer())->update([
            'statut' => StatutPaiement::EnVerification, 'passerelle' => 'wave', 'est_test' => false, 'transaction_id' => $transaction, 'capture' => $chemin, 'capture_empreinte' => $empreinte,
            'telephone' => $telephone ? preg_replace('/[^\d+]/', '', $telephone) : null, 'recu_le' => $recuLe, 'alertes' => implode(' ', $alertes) ?: null,
            'soumis_at' => now(), 'motif_refus' => null,
        ]);

        if ($pris === 0) {
            Storage::disk('local')->delete($chemin);

            throw ValidationException::withMessages(['transaction' => 'Ce paiement n’attend plus de reçu.']);
        }

        if ($ancienne && $ancienne !== $chemin) {
            Storage::disk('local')->delete($ancienne);
        }

        Prevenir::recuAVerifier($paiement->refresh());
    }

    /**
     * Un administrateur a retrouvé l'argent sur le compte Wave de l'organisation.
     *
     * @throws ValidationException
     */
    public static function validerRecu(Paiement $paiement, User $par): void
    {
        abort_unless(Staff::peutGerer($par, $paiement->organisation), 403);
        self::exigerUnRecu($paiement);
        self::confirmer($paiement, (string) $paiement->transaction_id, 0, ['verifie_par' => $par->id, 'verifie_at' => now()]);
        JournalAction::noter((int) $paiement->organisation_id, 'paiement', 'Reçu Wave validé : '.$paiement->reference.' ('.$paiement->montantAffiche().')', $paiement->user);
    }

    /**
     * @throws ValidationException
     */
    public static function refuserRecu(Paiement $paiement, User $par, string $motif): void
    {
        abort_unless(Staff::peutGerer($par, $paiement->organisation), 403);
        self::exigerUnRecu($paiement);

        // Le numéro de transaction est libéré : le client peut renvoyer un reçu corrigé.
        $pris = Paiement::query()->whereKey($paiement->id)->where('statut', StatutPaiement::EnVerification)
            ->update(['statut' => StatutPaiement::Refuse, 'motif_refus' => trim($motif), 'transaction_id' => null, 'verifie_par' => $par->id, 'verifie_at' => now()]);

        if ($pris === 1) {
            JournalAction::noter((int) $paiement->organisation_id, 'paiement', 'Reçu Wave refusé : '.$paiement->reference, $paiement->user);
            Prevenir::recuRefuse($paiement->refresh());
        }
    }

    private static function exigerUnRecu(Paiement $paiement): void
    {
        if ($paiement->refresh()->statut !== StatutPaiement::EnVerification) {
            throw ValidationException::withMessages(['paiement' => 'Ce paiement n’attend pas de vérification.']);
        }
    }

    /**
     * Redemande l'état des paiements récents de l'organisation courante : notification du prestataire, ou contrôle
     * régulier au cas où elle se perd.
     *
     * @return int paiements confirmés
     */
    public static function verifierLesRecents(int $heures = 48): int
    {
        return Paiement::query()->where('passerelle', 'saspay')->whereNotNull('session_id')
            ->whereIn('statut', [...StatutPaiement::aPayer(), StatutPaiement::Annule])
            ->where('updated_at', '>=', now()->subHours($heures))->orderByDesc('id')->limit(100)->get()
            ->filter(fn (Paiement $paiement): bool => self::verifier($paiement)->statut === StatutPaiement::Valide)->count();
    }

    /**
     * Pages SasPay de l'organisation courante à rouvrir : sa clé change.
     */
    public static function oublierLesPages(): void
    {
        Paiement::query()->where('passerelle', 'saspay')->whereIn('statut', [...StatutPaiement::aPayer(), StatutPaiement::Annule])->update(['session_id' => null, 'url_paiement' => null]);
    }

    /**
     * Le client renonce à un achat qu'il n'a pas payé. Le prestataire est interrogé d'abord : l'argent est peut-être
     * déjà parti.
     *
     * @throws ValidationException
     */
    public static function annulerParClient(Paiement $paiement, ?User $client): void
    {
        self::controlerLeClient($paiement, $client);
        self::verifier($paiement);

        if ($paiement->statut === StatutPaiement::Valide) {
            throw ValidationException::withMessages(['paiement' => 'Ce paiement est confirmé : contactez l’organisation pour un remboursement.']);
        }

        if ($paiement->statut === StatutPaiement::EnVerification) {
            throw ValidationException::withMessages(['paiement' => 'Votre reçu est en cours de vérification : contactez l’organisation pour annuler.']);
        }

        if ($motif = $paiement->payable?->motifNonAnnulable()) {
            throw ValidationException::withMessages(['paiement' => $motif]);
        }

        DB::transaction(function () use ($paiement): void {
            if (Paiement::query()->whereKey($paiement->id)->whereIn('statut', StatutPaiement::aPayer())->update(['statut' => StatutPaiement::Annule]) === 0) {
                throw ValidationException::withMessages(['paiement' => 'Ce paiement vient de changer : rechargez la page.']);
            }

            $paiement->refresh()->payable?->apresAnnulation($paiement);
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

        if ($paiement->refresh()->statut === StatutPaiement::EnVerification) {
            throw ValidationException::withMessages(['paiement' => 'Un reçu Wave attend votre vérification pour cet achat : validez-le ou refusez-le d’abord dans « Paiements ».']);
        }

        Paiement::query()->whereKey($paiement->id)->whereIn('statut', StatutPaiement::aPayer())->update(['statut' => StatutPaiement::Annule]);

        return $paiement->refresh()->statut === StatutPaiement::Valide;
    }

    /**
     * L'organisation a remboursé le client, hors du site : écriture inverse dans le registre.
     */
    public static function noterRemboursement(Paiement $paiement, User $par): void
    {
        abort_unless(Staff::peutGerer($par, $paiement->organisation), 403);

        DB::transaction(function () use ($paiement, $par): void {
            if (Paiement::query()->whereKey($paiement->id)->where('statut', StatutPaiement::Valide)->update(['statut' => StatutPaiement::Rembourse]) === 0) {
                return;
            }

            Ecriture::remboursement($paiement->refresh());
            Affiliation::annuler($paiement);
            JournalAction::noter((int) $paiement->organisation_id, 'paiement', 'Paiement '.$paiement->reference.' noté remboursé ('.$paiement->montantAffiche().')');
            Log::info('Paiement noté remboursé', ['paiement' => $paiement->reference, 'par' => $par->id]);
        });
    }
}
