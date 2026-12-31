<?php

namespace App\Support\Organisations;

use App\Enums\RoleOrganisation;
use App\Models\JournalAction;
use App\Models\Membre;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff d'une organisation (cahier des charges, module Organisation) : le propriétaire et les administrateurs
 * ajoutent des membres par leur e-mail, changent leur rôle et les retirent. Le propriétaire ne se touche pas,
 * et personne ne modifie son propre rôle (pour ne jamais perdre l'accès par erreur).
 */
final class Staff
{
    /**
     * Rôles qu'on peut donner depuis l'espace organisateur.
     *
     * @return array<string, string>
     */
    public static function rolesAttribuables(): array
    {
        return collect([RoleOrganisation::Administrateur, RoleOrganisation::GestionnaireMatch, RoleOrganisation::Controleur])
            ->mapWithKeys(fn (RoleOrganisation $role): array => [$role->value => $role->libelle()])
            ->all();
    }

    /**
     * Le staff se change par ses administrateurs, et par la plateforme depuis sa console.
     */
    private static function peutChanger(User $par, Organisation $organisation): bool
    {
        return $par->estSuperAdmin() || self::peutGerer($par, $organisation);
    }

    /**
     * La plateforme confie l'organisation à un autre compte ; l'ancien propriétaire en reste administrateur.
     *
     * @throws ValidationException
     */
    public static function changerDeProprietaire(Organisation $organisation, User $par, string $email): User
    {
        abort_unless($par->estSuperAdmin(), 403);
        $nouveau = self::compte($email);
        $actuel = $organisation->roleDe($nouveau);

        if ($actuel === RoleOrganisation::PresidentEquipe || $actuel === RoleOrganisation::Proprietaire || $nouveau->estBloque()) {
            throw ValidationException::withMessages(['email' => match (true) {
                $nouveau->estBloque() => 'Ce compte est bloqué.',
                $actuel === RoleOrganisation::Proprietaire => 'Ce compte est déjà le propriétaire.',
                default => 'Cette personne est président d’équipe dans cette organisation : elle ne peut pas en être propriétaire.',
            }]);
        }

        DB::transaction(function () use ($organisation, $nouveau): void {
            $organisation->adhesions()->where('role', RoleOrganisation::Proprietaire)->get()->each(fn (Membre $membre) => $membre->forceFill(['role' => RoleOrganisation::Administrateur])->save());
            $organisation->membres()->syncWithoutDetaching([$nouveau->id => ['role' => RoleOrganisation::Proprietaire->value]]);
            app(Roles::class)->oublier();
            JournalAction::noter($organisation, 'role', 'Nouveau propriétaire, nommé par la plateforme', $nouveau);
        });

        return $nouveau;
    }

    /**
     * @throws ValidationException
     */
    private static function compte(string $email): User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first()
            ?? throw ValidationException::withMessages(['email' => 'Aucun compte avec cet e-mail : la personne doit d’abord créer son compte, puis vous l’ajoutez.']);
    }

    public static function peutGerer(?User $user, Organisation $organisation): bool
    {
        return $user !== null && ($organisation->roleDe($user)?->peutAdministrer() ?? false);
    }

    /**
     * @throws ValidationException
     */
    public static function ajouter(Organisation $organisation, User $par, string $email, RoleOrganisation $role): User
    {
        self::verifier($organisation, $par, $role);

        $user = self::compte($email);
        $actuel = $organisation->roleDe($user);

        if ($actuel === RoleOrganisation::PresidentEquipe) {
            throw ValidationException::withMessages(['email' => 'Cette personne est président d’équipe dans votre organisation : elle ne peut pas aussi faire partie du staff.']);
        }

        if ($actuel !== null) {
            throw ValidationException::withMessages(['email' => 'Cette personne fait déjà partie du staff ('.$actuel->libelle().').']);
        }

        $limite = $organisation->forfait?->max_staff;

        if ($limite !== null && $organisation->membres()->wherePivotIn('role', array_map(fn (RoleOrganisation $role): string => $role->value, RoleOrganisation::rolesStaff()))->count() >= $limite) {
            throw ValidationException::withMessages(['email' => 'Votre forfait '.$organisation->forfait->nom.' permet '.$limite.' membres du staff, propriétaire compris. Retirez un membre ou changez de forfait.']);
        }

        $organisation->ajouterMembre($user, $role);
        JournalAction::noter($organisation, 'role', 'Ajouté au staff : '.$role->libelle(), $user);

        return $user;
    }

    /**
     * @throws ValidationException
     */
    public static function changerRole(Organisation $organisation, User $par, Membre $membre, RoleOrganisation $role): void
    {
        self::verifier($organisation, $par, $role);
        self::verifierModifiable($organisation, $par, $membre);

        $ancien = $membre->role;
        $membre->role = $role;
        $membre->save();
        JournalAction::noter($organisation, 'role', $ancien->libelle().' devient '.$role->libelle(), User::query()->find($membre->user_id));
    }

    /**
     * @throws ValidationException
     */
    public static function retirer(Organisation $organisation, User $par, Membre $membre): void
    {
        abort_unless(self::peutChanger($par, $organisation), 403);
        self::verifierModifiable($organisation, $par, $membre);

        JournalAction::noter($organisation, 'role', 'Retiré du staff : '.$membre->role->libelle(), User::query()->find($membre->user_id));
        $membre->delete();
    }

    private static function verifier(Organisation $organisation, User $par, RoleOrganisation $role): void
    {
        abort_unless(self::peutChanger($par, $organisation), 403);

        if (! array_key_exists($role->value, self::rolesAttribuables())) {
            throw ValidationException::withMessages(['role' => 'Ce rôle ne se donne pas depuis le staff.']);
        }
    }

    private static function verifierModifiable(Organisation $organisation, User $par, Membre $membre): void
    {
        abort_unless((int) $membre->organisation_id === (int) $organisation->getKey(), 404);

        if ($membre->role === RoleOrganisation::Proprietaire) {
            throw ValidationException::withMessages(['role' => 'Le propriétaire de l’organisation ne se modifie pas et ne se retire pas.']);
        }

        if ((int) $membre->user_id === (int) $par->getKey()) {
            throw ValidationException::withMessages(['role' => 'Vous ne pouvez pas modifier votre propre rôle : demandez-le à un autre administrateur.']);
        }

        if (! $membre->role->estStaff()) {
            throw ValidationException::withMessages(['role' => 'Les présidents d’équipe se gèrent dans les demandes de présidence.']);
        }
    }
}
