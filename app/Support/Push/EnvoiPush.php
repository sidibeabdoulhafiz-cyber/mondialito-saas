<?php

namespace App\Support\Push;

use App\Models\AbonnementPush;
use Illuminate\Support\Collection;

/**
 * Transport des alertes vers les navigateurs (repris de Mondialito Sports) : Web Push standard (VAPID).
 */
interface EnvoiPush
{
    /**
     * @param  Collection<int, AbonnementPush>  $abonnements
     * @param  array<string, mixed>  $chargeUtile
     * @return array<int, string> résultat par abonnement : « ok », « expire » (à supprimer) ou « echec »
     */
    public function envoyer(Collection $abonnements, array $chargeUtile): array;

    public function estConfigure(): bool;
}
