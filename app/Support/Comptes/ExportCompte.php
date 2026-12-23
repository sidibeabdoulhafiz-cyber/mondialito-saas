<?php

namespace App\Support\Comptes;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Export des données d'un compte à sa demande (cahier des charges, loi ivoirienne n° 2013-450) : tout ce qui le
 * concerne dans toutes les organisations, sans secret (mot de passe, clés) ni donnée d'une autre personne.
 */
final class ExportCompte
{
    /**
     * @return array<string, mixed>
     */
    public static function donnees(User $compte, User $par): array
    {
        abort_unless($par->estSuperAdmin(), 403);
        Log::info('Données d’un compte exportées par la plateforme', ['compte' => $compte->id, 'par' => $par->id]);

        return [
            'exporte_le' => now()->toIso8601String(),
            'compte' => [
                'nom' => $compte->name,
                'email' => $compte->email,
                'email_confirme_le' => $compte->email_verified_at?->toIso8601String(),
                'inscrit_le' => $compte->created_at?->toIso8601String(),
                'double_authentification' => filled($compte->getAppAuthenticationSecret()),
            ],
            'organisations' => self::lignes('membres', 'user_id', $compte->id, ['membres.role', 'membres.created_at as depuis']),
            'demandes_presidence' => self::lignes('demandes_presidence', 'user_id', $compte->id, ['demandes_presidence.telephone', 'equipe', 'message', 'demandes_presidence.statut', 'reponse', 'demandes_presidence.created_at as envoyee_le']),
            'equipes_presidees' => self::lignes('equipes', 'president_id', $compte->id, ['equipes.nom', 'equipes.ville', 'equipes.telephone', 'equipes.statut', 'equipes.created_at as inscrite_le']),
            'reclamations' => self::lignes('reclamations', 'user_id', $compte->id, ['motif', 'reclamations.statut', 'reponse', 'reclamations.created_at as envoyee_le']),
            'votes' => self::lignes('vote_participations', 'user_id', $compte->id, ['votes.titre as vote', 'vote_candidats.nom as candidat', 'voix', 'vote_participations.statut', 'vote_participations.created_at as vote_le'],
                fn ($requete) => $requete->join('votes', 'votes.id', '=', 'vote_participations.vote_id')->join('vote_candidats', 'vote_candidats.id', '=', 'vote_participations.vote_candidat_id')),
            'commandes_de_billets' => self::lignes('commandes_billets', 'user_id', $compte->id, ['offres_billets.libelle as offre', 'quantite', 'montant', 'commandes_billets.statut', 'commandes_billets.created_at as commandee_le'],
                fn ($requete) => $requete->join('offres_billets', 'offres_billets.id', '=', 'commandes_billets.offre_billet_id')),
            'commandes_de_licences' => self::lignes('commandes_licences', 'user_id', $compte->id, ['quantite', 'montant', 'commandes_licences.statut', 'commandes_licences.created_at as commandee_le']),
            'paiements' => self::lignes('paiements', 'user_id', $compte->id, ['reference', 'paiements.montant', 'paiements.statut', 'paye_at as paye_le', 'est_test']),
            'articles' => self::lignes('actualites', 'user_id', $compte->id, ['titre', 'actualites.created_at as ecrit_le']),
            'messages_de_contact' => self::lignes('demandes_contact', 'email', $compte->email, ['demandes_contact.*'])
                ->map(fn (array $ligne): array => collect($ligne)->only(['organisation', 'reference', 'nom', 'email', 'telephone', 'sujet', 'message', 'created_at'])->all()),
            'clubs_presides' => DB::table('clubs')->where('president_id', $compte->id)->pluck('nom'),
            'appareils_abonnes_aux_alertes' => DB::table('abonnements_push')->where('user_id', $compte->id)->count(),
        ];
    }

    /**
     * Lignes d'une table métier, avec le nom de l'organisation.
     *
     * @param  list<string>  $colonnes
     * @return Collection<int, array<string, mixed>>
     */
    private static function lignes(string $table, string $cle, int|string $valeur, array $colonnes, ?callable $completer = null): Collection
    {
        return DB::table($table)->join('organisations', 'organisations.id', '=', $table.'.organisation_id')
            ->when($completer !== null, $completer)
            ->where($table.'.'.$cle, $valeur)->orderBy($table.'.created_at')
            ->get([...$colonnes, 'organisations.nom as organisation'])->map(fn (object $ligne): array => (array) $ligne);
    }
}
