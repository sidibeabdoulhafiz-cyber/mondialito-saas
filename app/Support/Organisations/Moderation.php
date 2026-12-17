<?php

namespace App\Support\Organisations;

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Console plateforme (cahier des charges : le super-administrateur valide les organisations et suspend un compte).
 * Une organisation créée attend sa validation ; suspendue, sa gestion ferme mais ses pages publiques restent.
 */
final class Moderation
{
    public static function valider(Organisation $organisation, User $par): void
    {
        self::verifier($par);
        self::exiger($organisation, StatutOrganisation::EnAttente, 'Seule une organisation en attente se valide.');

        $organisation->forceFill(['statut' => StatutOrganisation::Active, 'valide_at' => now()])->save();
    }

    public static function suspendre(Organisation $organisation, User $par, string $motif): void
    {
        self::verifier($par);
        self::exiger($organisation, StatutOrganisation::Active, 'Seule une organisation active se suspend.');

        $organisation->forceFill(['statut' => StatutOrganisation::Suspendue, 'suspendu_at' => now(), 'motif_suspension' => trim($motif)])->save();
    }

    public static function reactiver(Organisation $organisation, User $par): void
    {
        self::verifier($par);
        self::exiger($organisation, StatutOrganisation::Suspendue, 'Seule une organisation suspendue se réactive.');

        $organisation->forceFill(['statut' => StatutOrganisation::Active, 'suspendu_at' => null, 'motif_suspension' => null])->save();
    }

    public static function proprietaire(Organisation $organisation): ?User
    {
        return $organisation->membres()->wherePivot('role', RoleOrganisation::Proprietaire->value)->first();
    }

    private static function verifier(User $par): void
    {
        abort_unless($par->estSuperAdmin(), 403);
    }

    private static function exiger(Organisation $organisation, StatutOrganisation $statut, string $message): void
    {
        if ($organisation->statut !== $statut) {
            throw ValidationException::withMessages(['statut' => $message]);
        }
    }
}
