<?php

namespace App\Support\Organisations;

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Models\Forfait;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Facturation\Avantages;
use Carbon\CarbonInterface;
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

        $organisation->forceFill(['statut' => StatutOrganisation::Active, 'valide_at' => now(), 'acces_refuse_at' => null, 'acces_reponse' => null])->save();
        JournalAction::noter($organisation, 'organisation', 'Accès validé par la plateforme');
        Avantages::recompenserLeParrainage($organisation, 'validation');
        DemandeAcces::prevenirLOrganisateur($organisation, 'Votre accès organisateur est ouvert', ['« '.$organisation->nom.' » est validée : vos pages publiques sont en ligne.']);
    }

    public static function suspendre(Organisation $organisation, User $par, string $motif): void
    {
        self::verifier($par);
        self::exiger($organisation, StatutOrganisation::Active, 'Seule une organisation active se suspend.');

        $organisation->forceFill(['statut' => StatutOrganisation::Suspendue, 'suspendu_at' => now(), 'motif_suspension' => trim($motif)])->save();
        JournalAction::noter($organisation, 'organisation', 'Suspendue par la plateforme : '.trim($motif));
    }

    public static function reactiver(Organisation $organisation, User $par): void
    {
        self::verifier($par);
        self::exiger($organisation, StatutOrganisation::Suspendue, 'Seule une organisation suspendue se réactive.');

        $organisation->forceFill(['statut' => StatutOrganisation::Active, 'suspendu_at' => null, 'suspendue_pour_impaye' => false, 'motif_suspension' => null])->save();
        JournalAction::noter($organisation, 'organisation', 'Réactivée par la plateforme');
    }

    /**
     * Forfait attribué par la plateforme ; aucun forfait = organisation pilote, sans limite.
     */
    public static function changerDeForfait(Organisation $organisation, User $par, ?Forfait $forfait): void
    {
        self::verifier($par);

        if ($organisation->forfait_id !== $forfait?->id) {
            $organisation->forceFill(['forfait_id' => $forfait?->id, 'abonne_at' => $forfait ? now() : null])->save();
        }

        JournalAction::noter($organisation, 'organisation', 'Forfait : '.($forfait?->nom ?? 'aucun (pilote)'));
        Avantages::appliquerLesMois($organisation);
    }

    /**
     * Abonnement offert jusqu'à cette date (organisateurs pilotes), ou null.
     */
    public static function offrirLAbonnement(Organisation $organisation, User $par, ?CarbonInterface $jusquau): void
    {
        self::verifier($par);

        $organisation->forceFill(['abonnement_offert_jusquau' => $jusquau?->toDateString()])->save();
        JournalAction::noter($organisation, 'organisation', $jusquau ? 'Abonnement offert jusqu’au '.$jusquau->format('d/m/Y') : 'Abonnement offert : fin');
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
