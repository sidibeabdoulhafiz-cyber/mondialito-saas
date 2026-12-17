<?php

namespace App\Support\Push;

use GuzzleHttp\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Web Push standard signé avec les clés VAPID de la plateforme (bibliothèque minishlink/web-push).
 */
class EnvoiWebPush implements EnvoiPush
{
    public function estConfigure(): bool
    {
        return filled(config('services.webpush.cle_publique')) && filled(config('services.webpush.cle_privee'));
    }

    /**
     * Version 11 : le 3e argument est un client HTTP (PSR-18) ; le délai se règle sur le client.
     */
    public function creerWebPush(): WebPush
    {
        // Sans GMP ni BCMath, la bibliothèque émet un simple avis (calculs plus lents) : on l'ignore.
        set_error_handler(fn (int $type, string $message): bool => $type === E_USER_NOTICE && str_contains($message, 'GMP or BCMath'), E_USER_NOTICE);

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('services.webpush.contact'),
                    'publicKey' => config('services.webpush.cle_publique'),
                    'privateKey' => config('services.webpush.cle_privee'),
                ],
            ], ['TTL' => 86400, 'urgency' => 'normal'], new Client(['timeout' => 20]));
        } finally {
            restore_error_handler();
        }

        $webPush->setReuseVAPIDHeaders(true);

        return $webPush;
    }

    public function envoyer(Collection $abonnements, array $chargeUtile): array
    {
        if (! $this->estConfigure() || $abonnements->isEmpty()) {
            return $abonnements->mapWithKeys(fn ($abonnement): array => [$abonnement->id => 'echec'])->all();
        }

        $webPush = $this->creerWebPush();
        $options = array_intersect_key((array) ($chargeUtile['_options'] ?? []), array_flip(['TTL', 'urgency', 'topic']));
        unset($chargeUtile['_options']);
        $json = (string) json_encode($chargeUtile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $parEndpoint = [];

        foreach ($abonnements as $abonnement) {
            $parEndpoint[$abonnement->endpoint] = $abonnement->id;
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $abonnement->endpoint,
                'publicKey' => $abonnement->cle_p256dh,
                'authToken' => $abonnement->cle_auth,
                'contentEncoding' => $abonnement->encodage ?: 'aes128gcm',
            ]), $json, $options);
        }

        $resultats = [];

        foreach ($webPush->flush(100) as $rapport) {
            $id = $parEndpoint[$rapport->getEndpoint()] ?? null;

            if ($id === null) {
                continue;
            }

            if ($rapport->isSuccess()) {
                $resultats[$id] = 'ok';
            } elseif ($rapport->isSubscriptionExpired()) {
                $resultats[$id] = 'expire';
            } else {
                $resultats[$id] = 'echec';
                Log::warning('Web Push : envoi refusé', ['abonnement' => $id, 'raison' => $rapport->getReason()]);
            }
        }

        return $resultats;
    }
}
