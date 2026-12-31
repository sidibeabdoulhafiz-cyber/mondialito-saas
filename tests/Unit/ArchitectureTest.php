<?php

use App\Models\Club;
use App\Models\CodePromo;
use App\Models\Concerns\AppartientAOrganisation;
use App\Models\Contrat;
use App\Models\Entraineur;
use App\Models\ErreurApplication;
use App\Models\Forfait;
use App\Models\Membre;
use App\Models\ModeleAffiche;
use App\Models\OffrePartenaire;
use App\Models\Organisation;
use App\Models\Reglage;
use App\Models\RegleCommission;
use App\Models\Sportif;
use App\Models\User;

/*
 * Tout modèle métier doit être filtré par organisation.
 * Un nouveau modèle qui oublie le trait fait échouer ce test.
 * Seuls les modèles de plateforme (comptes, organisations, appartenances, forfaits) en sont exemptés.
 */
arch('chaque modèle métier appartient à une organisation')
    ->expect('App\Models')
    ->classes()
    ->toUseTrait(AppartientAOrganisation::class)
    ->ignoring([
        User::class,
        Organisation::class,
        Membre::class,
        // Forfaits : réglés par la plateforme, communs à toutes les organisations.
        Forfait::class,
        // Contrat, commissions, réglages, codes promo, modèles d'affiches et erreurs du site : tenus par la plateforme.
        Contrat::class,
        RegleCommission::class,
        Reglage::class,
        CodePromo::class,
        ErreurApplication::class,
        ModeleAffiche::class,
        OffrePartenaire::class,
        // Carrières : communes à toutes les organisations.
        Sportif::class,
        Club::class,
        Entraineur::class,
        'App\Models\Concerns',
        'App\Models\Scopes',
    ]);
