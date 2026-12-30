<?php

namespace App\Support\Comptes;

use App\Enums\RoleOrganisation;
use App\Models\User;
use App\Support\Organisations\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Suppression d'un compte sur demande, par la plateforme (repris de Mondialito Sports : SuppressionCompte).
 *  - Compte sans historique : supprimé définitivement.
 *  - Compte avec votes, commandes de billets ou de licences, équipes ou clubs présidés, ou articles : ces traces doivent rester (résultats des votes,
 *    historique des tournois). Le compte est donc ANONYMISÉ : nom, e-mail, mot de passe et alertes effacés, il quitte
 *    toutes les organisations, plus aucune connexion possible.
 * Jamais son propre compte, jamais le dernier super administrateur, jamais le dernier administrateur d'une organisation.
 */
final class SuppressionCompte
{
    /**
     * Ce qui empêche une suppression définitive : [libellé => nombre]. Compté en base, toutes organisations confondues.
     *
     * @return array<string, int>
     */
    public static function historique(User $compte): array
    {
        return array_filter([
            'vote(s)' => DB::table('vote_participations')->where('user_id', $compte->id)->count(),
            'commande(s) de billets' => DB::table('commandes_billets')->where('user_id', $compte->id)->count(),
            'commande(s) de licences' => DB::table('commandes_licences')->where('user_id', $compte->id)->count(),
            'paiement(s)' => DB::table('paiements')->where('user_id', $compte->id)->count(),
            'équipe(s) présidée(s)' => DB::table('equipes')->where('president_id', $compte->id)->count(),
            'club(s) présidé(s)' => DB::table('clubs')->where('president_id', $compte->id)->count(),
            'article(s)' => DB::table('actualites')->where('user_id', $compte->id)->count(),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public static function verifier(User $compte, User $par): void
    {
        if ($compte->is($par)) {
            throw ValidationException::withMessages(['compte' => 'Vous ne pouvez pas supprimer votre propre compte.']);
        }

        if ($compte->estSuperAdmin() && User::query()->where('est_super_admin', true)->whereNull('supprime_at')->count() <= 1) {
            throw ValidationException::withMessages(['compte' => 'Il faut garder au moins un super administrateur.']);
        }

        $administrateurs = [RoleOrganisation::Proprietaire->value, RoleOrganisation::Administrateur->value];
        $seulAdministrateur = DB::table('membres')->where('user_id', $compte->id)->whereIn('role', $administrateurs)->pluck('organisation_id')
            ->filter(fn (int $organisation): bool => DB::table('membres')->where('organisation_id', $organisation)->whereIn('role', $administrateurs)->count() <= 1);

        if ($seulAdministrateur->isNotEmpty()) {
            throw ValidationException::withMessages(['compte' => 'Ce compte est le seul administrateur de '.DB::table('organisations')->whereIn('id', $seulAdministrateur)->pluck('nom')->implode(', ')
                .' : nommez d’abord un autre administrateur.']);
        }
    }

    /**
     * @return 'supprime'|'anonymise'
     *
     * @throws ValidationException
     */
    public static function supprimer(User $compte, User $par): string
    {
        self::verifier($compte, $par);
        $id = $compte->id;

        return DB::transaction(function () use ($compte, $par, $id): string {
            DB::table('sessions')->where('user_id', $id)->delete();
            DB::table('abonnements_push')->where('user_id', $id)->delete();

            if (self::historique($compte) === []) {
                $compte->delete();
                Log::info('Compte supprimé par la plateforme', ['compte' => $id, 'par' => $par->id]);

                return 'supprime';
            }

            DB::table('membres')->where('user_id', $id)->delete();
            app(Roles::class)->oublier();
            DB::table('demandes_presidence')->where('user_id', $id)->delete();
            // Les ventes restent dans la comptabilité de l'organisation, sans le nom des personnes.
            foreach (DB::table('commandes_billets')->where('user_id', $id)->get(['id', 'quantite']) as $commande) {
                DB::table('commandes_billets')->where('id', $commande->id)->update(['titulaires' => json_encode(array_fill(0, (int) $commande->quantite, 'Nom effacé')), 'client_nom' => null, 'client_email' => null, 'client_telephone' => null, 'cle' => null]);
                DB::table('billets')->where('commande_billet_id', $commande->id)->update(['titulaire' => 'Nom effacé']);
            }
            DB::table('vote_participations')->where('user_id', $id)->update(['client_nom' => null, 'client_email' => null, 'client_telephone' => null, 'cle' => null]);
            // Reçus Wave : l'image et le téléphone partent, le numéro de transaction reste pour la comptabilité.
            Storage::disk('local')->delete(DB::table('paiements')->where('user_id', $id)->whereNotNull('capture')->pluck('capture')->all());
            DB::table('paiements')->where('user_id', $id)->update(['capture' => null, 'telephone' => null]);
            $compte->forceFill([
                'name' => 'Compte supprimé n° '.$id,
                'email' => 'supprime-'.$id.'-'.Str::lower(Str::random(6)).'@compte-supprime.invalid',
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,
                'app_authentication_secret' => null,
                'app_authentication_recovery_codes' => null,
                'email_verified_at' => null,
                'est_super_admin' => false,
                'supprime_at' => now(),
            ])->save();
            Log::info('Compte anonymisé par la plateforme', ['compte' => $id, 'par' => $par->id]);

            return 'anonymise';
        });
    }
}
