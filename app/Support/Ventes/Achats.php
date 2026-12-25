<?php

namespace App\Support\Ventes;

use App\Models\CommandeBillet;
use App\Models\Paiement;
use App\Models\User;
use App\Models\VoteParticipation;
use App\Support\OrganisationCourante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Achats faits sans compte.
 */
final class Achats
{
    /**
     * Achat d'un lien secret, dans l'organisation courante.
     */
    public static function trouver(string $cle): CommandeBillet|VoteParticipation|null
    {
        return CommandeBillet::query()->where('cle', $cle)->first() ?? VoteParticipation::query()->where('cle', $cle)->first();
    }

    /**
     * Une adresse e-mail confirmée retrouve dans son compte ce qu'elle avait acheté sans compte.
     */
    public static function rattacher(User $compte): void
    {
        app(OrganisationCourante::class)->sansFiltre(fn () => DB::transaction(function () use ($compte): void {
            foreach ([CommandeBillet::class, VoteParticipation::class] as $modele) {
                $ids = $modele::query()->whereNull('user_id')->where('client_email', Str::lower($compte->email))->pluck('id');

                if ($ids->isNotEmpty()) {
                    $modele::query()->whereKey($ids)->update(['user_id' => $compte->id]);
                    Paiement::query()->where('payable_type', (new $modele)->getMorphClass())->whereIn('payable_id', $ids)->whereNull('user_id')->update(['user_id' => $compte->id]);
                }
            }
        }));
    }
}
