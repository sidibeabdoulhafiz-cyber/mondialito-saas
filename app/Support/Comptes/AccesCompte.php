<?php

namespace App\Support\Comptes;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Accès d'un compte à la plateforme : le bloquer sans rien effacer, le débloquer, nommer ou retirer un super
 * administrateur. Jamais sur soi-même : il reste donc toujours au moins un super administrateur actif.
 */
final class AccesCompte
{
    /**
     * @throws ValidationException
     */
    public static function bloquer(User $compte, User $par, string $motif): void
    {
        self::verifier($compte, $par);

        $compte->forceFill(['bloque_at' => now(), 'motif_blocage' => trim($motif), 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $compte->id)->delete();
        Log::info('Compte bloqué par la plateforme', ['compte' => $compte->id, 'par' => $par->id]);
    }

    /**
     * @throws ValidationException
     */
    public static function debloquer(User $compte, User $par): void
    {
        self::verifier($compte, $par);

        $compte->forceFill(['bloque_at' => null, 'motif_blocage' => null])->save();
        Log::info('Compte débloqué par la plateforme', ['compte' => $compte->id, 'par' => $par->id]);
    }

    /**
     * @throws ValidationException
     */
    public static function nommerSuperAdmin(User $compte, User $par): void
    {
        self::verifier($compte, $par);

        if ($compte->estBloque() || ! $compte->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['compte' => 'Ce compte doit être actif et avoir confirmé son adresse e-mail.']);
        }

        $compte->forceFill(['est_super_admin' => true])->save();
        Log::info('Super administrateur nommé', ['compte' => $compte->id, 'par' => $par->id]);
    }

    /**
     * @throws ValidationException
     */
    public static function retirerSuperAdmin(User $compte, User $par): void
    {
        self::verifier($compte, $par);

        $compte->forceFill(['est_super_admin' => false])->save();
        Log::info('Super administrateur retiré', ['compte' => $compte->id, 'par' => $par->id]);
    }

    /**
     * @throws ValidationException
     */
    private static function verifier(User $compte, User $par): void
    {
        abort_unless($par->estSuperAdmin(), 403);

        if ($compte->is($par) || $compte->supprime_at !== null) {
            throw ValidationException::withMessages(['compte' => $compte->is($par) ? 'Vous ne pouvez pas changer votre propre accès.' : 'Ce compte est supprimé.']);
        }
    }
}
