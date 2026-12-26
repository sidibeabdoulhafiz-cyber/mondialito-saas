<?php

namespace App\Support\Organisations;

use App\Filament\Organisateur\Pages\Aide;
use App\Mail\MessagePlateforme;
use App\Models\DemandeSupport;
use App\Models\User;
use App\Support\OrganisationCourante;
use Illuminate\Support\Facades\Mail;

/**
 * Réponse de la plateforme à la question d'un organisateur.
 */
final class Support
{
    public static function repondre(DemandeSupport $demande, User $par, string $reponse): void
    {
        abort_unless($par->estSuperAdmin(), 403);
        app(OrganisationCourante::class)->pour($demande->organisation, fn () => $demande->forceFill(['reponse' => trim($reponse), 'repondue_at' => now()])->save());

        if ($demande->user) {
            rescue(fn () => Mail::to($demande->user->email)->send(new MessagePlateforme('Réponse à votre question : '.$demande->sujet, [$demande->reponse],
                Aide::getUrl(panel: 'organisateur', tenant: $demande->organisation), 'Ouvrir l’aide')));
        }
    }
}
