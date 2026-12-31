<?php

namespace App\Support\Organisations;

use App\Enums\RoleOrganisation;
use App\Models\Membre;

/**
 * Rôles déjà lus pendant la requête en cours : une liste vérifie le même rôle à chaque ligne et à chaque bouton.
 * Rien n'est gardé d'une requête à l'autre, et tout changement de membre vide cette mémoire (voir Membre).
 */
final class Roles
{
    /** @var array<string, RoleOrganisation|null> */
    private array $lus = [];

    public function de(int $utilisateur, int $organisation): ?RoleOrganisation
    {
        $cle = $organisation.':'.$utilisateur;

        if (! array_key_exists($cle, $this->lus)) {
            $this->lus[$cle] = Membre::query()->where('organisation_id', $organisation)->where('user_id', $utilisateur)->first()?->role;
        }

        return $this->lus[$cle];
    }

    public function oublier(): void
    {
        $this->lus = [];
    }
}
