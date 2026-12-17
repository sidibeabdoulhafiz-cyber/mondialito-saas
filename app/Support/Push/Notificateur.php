<?php

namespace App\Support\Push;

use App\Enums\Fonction;
use App\Jobs\EnvoyerNotificationPush;
use App\Models\AbonnementPush;
use App\Models\NotificationPush;
use App\Support\OrganisationCourante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Crée les alertes (historique) et les envoie aux abonnés visés (repris de Mondialito Sports). Les abonnements
 * expirés sont supprimés ; après 5 échecs de suite, un abonnement est aussi retiré.
 */
class Notificateur
{
    public const ECHECS_MAX = 5;

    public function __construct(private EnvoiPush $transport) {}

    public function estPret(): bool
    {
        return $this->transport->estConfigure();
    }

    /**
     * Enregistre une alerte et l'envoie après la réponse au navigateur.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function programmer(array $donnees): NotificationPush
    {
        $notification = NotificationPush::query()->create([
            'titre' => Str::limit(trim($donnees['titre']), 117),
            'corps' => Str::limit(trim($donnees['corps']), 297),
        ] + $donnees);

        EnvoyerNotificationPush::dispatchAfterResponse($notification->id);

        return $notification;
    }

    /**
     * Alerte automatique liée à un article, un match ou un tournoi : une seule fois par événement, et seulement si
     * le forfait de l'organisation comprend les notifications.
     */
    public function automatique(string $declencheur, Model $source, ?string $theme, string $titre, string $corps, ?string $url, ?int $tournoiId = null): ?NotificationPush
    {
        $organisation = app(OrganisationCourante::class)->get();

        if (! $this->estPret() || ! $organisation?->aLaFonction(Fonction::Notifications)) {
            return null;
        }

        $deja = NotificationPush::query()->where('declencheur', $declencheur)
            ->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->exists();

        if ($deja) {
            return null;
        }

        return $this->programmer([
            'titre' => $titre, 'corps' => $corps, 'url' => $url,
            'cible' => $tournoiId ? 'tournoi' : 'theme', 'theme' => $theme, 'cible_tournoi_id' => $tournoiId, 'declencheur' => $declencheur,
            'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(),
        ]);
    }

    public function envoyer(NotificationPush $notification): NotificationPush
    {
        $charge = $notification->chargeUtile() + ['_options' => $notification->optionsEnvoi()];
        $succes = $echecs = $expires = $total = 0;

        $notification->destinataires()->chunkById(200, function (Collection $lot) use ($charge, &$succes, &$echecs, &$expires, &$total): void {
            $total += $lot->count();
            $resultats = $this->transport->envoyer($lot, $charge);

            foreach ($lot as $abonnement) {
                /** @var AbonnementPush $abonnement */
                match ($resultats[$abonnement->id] ?? 'echec') {
                    'ok' => [$succes++, $abonnement->forceFill(['echecs' => 0, 'dernier_envoi_at' => now()])->save()],
                    'expire' => [$expires++, $abonnement->delete()],
                    default => [$echecs++, $abonnement->echecs + 1 >= self::ECHECS_MAX ? $abonnement->delete() : $abonnement->increment('echecs')],
                };
            }
        });

        $notification->forceFill([
            'nb_cibles' => $total, 'nb_succes' => $succes, 'nb_echecs' => $echecs, 'nb_expires' => $expires,
            'statut' => match (true) {
                $total === 0 => 'sans_destinataire',
                $succes === 0 => 'echec',
                $succes < $total => 'partielle',
                default => 'envoyee',
            },
            'envoyee_at' => now(),
        ])->save();

        return $notification;
    }

    /**
     * Nombre d'abonnés visés, pour l'aperçu avant envoi.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function compter(array $donnees): int
    {
        return (new NotificationPush($donnees))->destinataires()->count();
    }
}
