<?php

namespace App\Jobs;

use App\Models\NotificationPush;
use App\Support\OrganisationCourante;
use App\Support\Push\Notificateur;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envoi d'une alerte enregistrée, dans le contexte de son organisation.
 */
class EnvoyerNotificationPush implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $notificationId) {}

    public function handle(Notificateur $notificateur, OrganisationCourante $organisationCourante): void
    {
        $notification = $organisationCourante->sansFiltre(fn (): ?NotificationPush => NotificationPush::query()->with('organisation')->find($this->notificationId));

        if ($notification?->statut !== 'en_attente') {
            return;
        }

        $organisationCourante->pour($notification->organisation, fn () => $notificateur->envoyer($notification));
    }
}
