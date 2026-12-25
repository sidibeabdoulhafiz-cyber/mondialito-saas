<?php

namespace App\Support\Organisations;

use App\Enums\StatutOrganisation;
use App\Enums\TypeAvantage;
use App\Models\Organisation;
use App\Models\Reglage;
use App\Models\User;

/**
 * Parrainage entre organisateurs (cahier des charges) : le lien d'une organisation est gardé 30 jours sur l'appareil du
 * filleul, puis rattaché à la première organisation qu'il crée. Les récompenses se règlent dans la console (voir Avantages).
 */
final class Parrainage
{
    public const COOKIE = 'parrainage';

    public static function lien(Organisation $organisation): string
    {
        return route('parrainage', ['code' => $organisation->code_parrainage]);
    }

    public static function parrain(?string $code): ?Organisation
    {
        return filled($code) ? Organisation::query()->where('code_parrainage', $code)->where('statut', StatutOrganisation::Active)->first() : null;
    }

    /**
     * Ce que gagne le parrain, tel que réglé dans la console.
     */
    public static function recompense(): string
    {
        $regle = Reglage::lire('parrainage');

        return $regle['actif'] && (int) $regle['parrain_valeur'] > 0
            ? 'Pour chacune, vous gagnez '.TypeAvantage::from($regle['parrain_type'])->decrire((int) $regle['parrain_valeur']).' dès qu’elle '.($regle['declencheur'] === 'tournoi' ? 'ouvre son premier tournoi' : 'est validée').'. '
            : '';
    }

    /**
     * On ne se parraine pas soi-même : le parrain ne peut pas être une organisation dont le créateur fait partie.
     */
    public static function rattacher(Organisation $organisation, User $createur, ?string $code): void
    {
        $parrain = self::parrain($code);

        if ($parrain && ! $parrain->is($organisation) && $parrain->roleDe($createur) === null) {
            $organisation->forceFill(['parrainee_par_id' => $parrain->id])->save();
        }
    }
}
