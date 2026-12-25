<?php

namespace App\Support\Paiements;

use App\Filament\Equipe\Pages\PagePaiement;
use App\Models\CompteEncaissement;
use App\Models\Paiement;
use App\Support\Marque;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Paiement en ligne avec SasPay (https://docs.saspay.me), repris de Mondialito Sports : page de paiement hébergée (Wave,
 * Orange Money, MTN, Moov, carte), sur le compte de l'organisation.
 *
 * Après le paiement, le retour du client, la notification signée et la vérification régulière redemandent tous l'état à
 * SasPay : le paiement n'est validé que si la transaction elle-même est « SUCCESS ». La clé ne quitte jamais le serveur.
 */
class PasserelleSasPay implements PasserellePaiement
{
    /** Frais déduits de ce que reçoit l'organisation, jamais ajoutés au client : il paie le prix affiché. */
    public const MODE_FRAIS = 'DEDUCTED';

    public function __construct(private CompteEncaissement $compte) {}

    public function nom(): string
    {
        return 'saspay';
    }

    public function estTest(): bool
    {
        return $this->compte->cleEstDeTest();
    }

    public function ouvrir(Paiement $paiement): array
    {
        $client = $paiement->user;
        $donnees = $this->creerSession(array_filter([
            'amount' => number_format($paiement->montant, 2, '.', ''),
            'currency' => 'XOF',
            'country' => config('paiements.pays'),
            'description' => Str::limit($paiement->libelle().' · '.$paiement->reference, 120, ''),
            'customer_email' => $client?->email,
            'customer_name' => $client?->name,
            'return_url' => PagePaiement::urlDe($paiement),
            'metadata' => ['reference' => $paiement->reference],
            'fee_charge_mode' => self::MODE_FRAIS,
        ], fn (mixed $valeur): bool => $valeur !== null && $valeur !== ''));

        return ['session' => (string) $donnees['id'], 'url' => (string) $donnees['checkout_url']];
    }

    public function etat(Paiement $paiement): array
    {
        $session = $this->lire('/checkout-sessions/'.rawurlencode((string) $paiement->session_id).'/status/');
        $statut = strtoupper((string) ($session['status'] ?? ''));
        $transaction = (string) ($session['transaction_id'] ?? '');

        if ($statut === 'PAID' && $transaction !== '') {
            // Preuve finale : la transaction elle-même doit être « SUCCESS ».
            $detail = $this->lire('/payments/'.rawurlencode($transaction).'/verify/');

            if (strtoupper((string) ($detail['status'] ?? '')) !== 'SUCCESS') {
                return ['statut' => 'en_attente'];
            }

            $this->controlerLeDebit($paiement, $detail);
            $net = $detail['net_amount'] ?? null;

            return ['statut' => 'paye', 'transaction' => $transaction, 'frais' => is_numeric($net) ? max(0, $paiement->montant - (int) round((float) $net)) : 0];
        }

        $echoue = in_array($statut, ['EXPIRED', 'CANCELLED', 'FAILED'], true) || strtoupper((string) ($session['transaction_status'] ?? '')) === 'FAILED';

        return ['statut' => $echoue ? 'echoue' : 'en_attente'];
    }

    /**
     * Essai de la clé : ouvre une page de paiement du plus petit montant, que personne ne paie.
     *
     * @throws RuntimeException
     */
    public function essayer(): void
    {
        $this->creerSession([
            'amount' => number_format(config('paiements.minimum'), 2, '.', ''), 'currency' => 'XOF', 'country' => config('paiements.pays'),
            'description' => 'Essai de connexion · '.Marque::nom(), 'return_url' => config('app.url'), 'fee_charge_mode' => self::MODE_FRAIS,
        ]);
    }

    /**
     * Notification signée : HMAC-SHA256 de « horodatage.corps brut », avec 5 minutes de tolérance.
     */
    public static function signatureValide(string $secret, string $corps, ?string $signature, ?string $horodatage): bool
    {
        if ($secret === '' || ! $signature || ! ctype_digit((string) $horodatage) || abs(now()->getTimestamp() - (int) $horodatage) > 300) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $horodatage.'.'.$corps, $secret), strtolower($signature));
    }

    /**
     * @param  array<string, mixed>  $corps
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function creerSession(array $corps): array
    {
        try {
            $reponse = $this->http()->post('/checkout-sessions/', $corps);
        } catch (ConnectionException $erreur) {
            Log::critical('SasPay injoignable depuis le serveur', ['organisation' => $this->compte->organisation_id, 'erreur' => $erreur->getMessage()]);

            throw new RuntimeException('Le service de paiement ne répond pas. Réessayez dans quelques minutes.');
        }

        $donnees = $this->donnees($reponse);

        if ($reponse->successful() && filled($donnees['checkout_url'] ?? null) && filled($donnees['id'] ?? null) && str_starts_with((string) $donnees['checkout_url'], 'https://')) {
            return $donnees;
        }

        $code = $reponse->status();
        $raison = self::raison($reponse);
        Log::log(in_array($code, [401, 403], true) ? 'critical' : 'warning', 'SasPay : page de paiement refusée', ['organisation' => $this->compte->organisation_id, 'statut' => $code, 'raison' => $raison]);

        throw new RuntimeException(match (true) {
            in_array($code, [401, 403], true) => 'Le paiement en ligne est indisponible : la clé SasPay de l’organisation est refusée.',
            $code === 429 => 'Beaucoup de paiements en même temps : réessayez dans une minute.',
            in_array($code, [400, 422], true) && $raison !== null => 'SasPay refuse ce paiement : '.$raison,
            default => 'Le paiement en ligne ne répond pas pour le moment. Réessayez dans quelques minutes.',
        });
    }

    /**
     * Sans réponse claire, rien ne change : on redemandera.
     *
     * @return array<string, mixed>
     */
    private function lire(string $chemin): array
    {
        try {
            $reponse = $this->http()->get($chemin);
        } catch (ConnectionException) {
            return [];
        }

        return $reponse->successful() ? $this->donnees($reponse) : [];
    }

    private function http(): PendingRequest
    {
        $url = $this->estTest() ? 'https://sandbox-api.saspay.me/api/v1' : 'https://api.saspay.me/api/v1';

        // Seules les coupures réseau sont retentées : jamais un refus.
        return Http::baseUrl($url)->withToken((string) $this->compte->saspay_cle)->acceptJson()->asJson()->connectTimeout(5)->timeout(20)
            ->retry(2, 500, fn (\Throwable $erreur): bool => $erreur instanceof ConnectionException, throw: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function donnees(Response $reponse): array
    {
        $json = $reponse->json();

        return match (true) {
            ! is_array($json) => [],
            is_array($json['data'] ?? null) => $json['data'],
            default => $json,
        };
    }

    /**
     * Raison lisible d'un refus, quelle que soit la forme de l'erreur.
     */
    private static function raison(Response $reponse): ?string
    {
        $json = $reponse->json();
        $erreur = is_array($json) ? ($json['error'] ?? $json['errors'] ?? $json) : null;

        if (is_string($erreur)) {
            return Str::limit($erreur, 200);
        }

        if (! is_array($erreur)) {
            return null;
        }

        $message = $erreur['message'] ?? $erreur['detail'] ?? null;

        if (is_string($message)) {
            return Str::limit($message, 200);
        }

        $champs = collect($erreur)->except(['code', 'success'])->flatten()->filter(fn (mixed $texte): bool => is_string($texte) && $texte !== '')->take(2);

        return $champs->isEmpty() ? null : Str::limit($champs->implode(' · '), 200);
    }

    /**
     * Le client doit avoir été débité exactement du prix affiché.
     *
     * @param  array<string, mixed>  $detail
     */
    private function controlerLeDebit(Paiement $paiement, array $detail): void
    {
        $debite = $detail['debited_amount'] ?? $detail['charged'] ?? null;

        if (is_numeric($debite) && (int) round((float) $debite) !== $paiement->montant) {
            Log::critical('SasPay : le client n’a pas été débité du prix affiché', ['paiement' => $paiement->reference, 'debite' => $debite]);
        }
    }
}
