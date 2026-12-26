<?php

namespace App\Http\Controllers;

use App\Models\CompteEncaissement;
use App\Models\Organisation;
use App\Support\OrganisationCourante;
use App\Support\Paiements\Paiements;
use App\Support\Paiements\PasserelleSasPay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Notifications de paiement SasPay (repris de Mondialito Sports). L'adresse désigne l'organisation et la signature le
 * prouve : elle est vérifiée avec le secret de cette organisation seulement. La notification ne valide rien d'elle-même,
 * elle fait redemander l'état des paiements à SasPay.
 */
class NotificationSasPayController extends Controller
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    /**
     * SasPay contrôle l'adresse avant de l'enregistrer.
     */
    public function enLigne(Organisation $organisation): JsonResponse
    {
        return response()->json(['ok' => true, 'service' => 'saspay']);
    }

    public function recevoir(Request $request, Organisation $organisation): JsonResponse
    {
        $compte = $this->organisationCourante->pour($organisation, fn (): ?CompteEncaissement => CompteEncaissement::query()->first());
        $corps = $request->getContent();

        if (! $compte || ! PasserelleSasPay::signatureValide((string) $compte->saspay_secret, $corps, $request->header('X-Webhook-Signature'), $request->header('X-Webhook-Timestamp'))) {
            // Réponse 200 sans rien traiter : SasPay essaie l'adresse avant que son secret ne soit enregistré ici.
            Log::warning('SasPay : notification sans signature valide, ignorée', ['organisation' => $organisation->id]);

            return response()->json(['ok' => true, 'traite' => false]);
        }

        $this->organisationCourante->pour($organisation, fn () => $compte->forceFill(['notification_at' => now()])->save());

        if (in_array($request->json('event'), ['transaction.success', 'transaction.failed'], true)) {
            // Réponse immédiate, contrôle juste après. Un même événement peut arriver plusieurs fois sans danger.
            app()->terminating(fn () => $this->organisationCourante->pour($organisation, fn (): int => Paiements::verifierLesRecents()));
        }

        return response()->json(['ok' => true, 'traite' => true]);
    }
}
