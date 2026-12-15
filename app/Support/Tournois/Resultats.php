<?php

namespace App\Support\Tournois;

use App\Enums\RoleOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Rencontre;
use App\Models\User;

/**
 * Déroulement d'un match : programmation, coup d'envoi, score, report, annulation, forfait
 * (repris de Mondialito Sports : FixtureResource et ForfaitService).
 */
class Resultats
{
    /**
     * Propriétaire, administrateurs et gestionnaires de match.
     */
    public static function peutGerer(?User $user, Rencontre $rencontre): bool
    {
        $role = $user ? $rencontre->tournoi->organisation->roleDe($user) : null;

        return ($role?->peutAdministrer() ?? false) || $role === RoleOrganisation::GestionnaireMatch;
    }

    public static function programmer(Rencontre $rencontre, mixed $dateHeure, ?string $terrain): void
    {
        self::verifierTournoiOuvert($rencontre);

        $rencontre->fill(['date_heure' => $dateHeure, 'terrain' => filled($terrain) ? trim($terrain) : null]);

        if ($rencontre->statut === StatutRencontre::Reporte) {
            $rencontre->statut = StatutRencontre::Planifie;
            $rencontre->motif_report = null;
        }

        $rencontre->save();
    }

    /**
     * Coup d'envoi : 0-0, le classement « en direct » en tient compte.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function demarrer(Rencontre $rencontre): void
    {
        self::verifierTournoiEnCours($rencontre);

        if (! in_array($rencontre->statut, [StatutRencontre::Planifie, StatutRencontre::Reporte], true)) {
            throw new RegleTournoiEnfreinte('Ce match ne peut pas commencer : il est '.mb_strtolower($rencontre->statut->getLabel()).'.');
        }

        $rencontre->forceFill(['statut' => StatutRencontre::EnCours, 'score_domicile' => 0, 'score_exterieur' => 0])->save();
    }

    /**
     * Score en direct, ou score final quand $terminer est vrai. Corriger un match terminé reste possible.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function enregistrerScore(Rencontre $rencontre, int $domicile, int $exterieur, bool $terminer): void
    {
        self::verifierTournoiEnCours($rencontre);

        if ($rencontre->statut === StatutRencontre::Annule || $rencontre->forfait) {
            throw new RegleTournoiEnfreinte('Ce match est '.($rencontre->forfait ? 'perdu par forfait : annulez d’abord le forfait.' : 'annulé.'));
        }

        if ($domicile < 0 || $exterieur < 0 || $domicile > 99 || $exterieur > 99) {
            throw new RegleTournoiEnfreinte('Un score va de 0 à 99.');
        }

        $rencontre->forceFill([
            'score_domicile' => $domicile,
            'score_exterieur' => $exterieur,
            'statut' => $terminer || $rencontre->statut === StatutRencontre::Termine ? StatutRencontre::Termine : StatutRencontre::EnCours,
        ])->save();
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    public static function reporter(Rencontre $rencontre, ?string $motif): void
    {
        self::verifierTournoiOuvert($rencontre);

        if ($rencontre->statut->aCommence() || $rencontre->forfait) {
            throw new RegleTournoiEnfreinte('Un match commencé ou joué ne se reporte pas.');
        }

        $rencontre->forceFill([
            'statut' => StatutRencontre::Reporte,
            'motif_report' => filled($motif) ? trim($motif) : null,
            'date_heure' => null,
        ])->save();
    }

    /**
     * Match annulé : il ne compte pas au classement.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function annuler(Rencontre $rencontre): void
    {
        self::verifierTournoiOuvert($rencontre);

        $rencontre->forceFill([
            'statut' => StatutRencontre::Annule,
            'score_domicile' => null,
            'score_exterieur' => null,
            'forfait' => null,
            'forfait_vainqueur_id' => null,
        ])->save();
    }

    /**
     * Le match redevient « à venir », sans score (erreur de saisie, match à rejouer).
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function remettreAVenir(Rencontre $rencontre): void
    {
        self::verifierTournoiOuvert($rencontre);

        $rencontre->forceFill([
            'statut' => StatutRencontre::Planifie,
            'score_domicile' => null,
            'score_exterieur' => null,
            'forfait' => null,
            'forfait_vainqueur_id' => null,
            'motif_report' => null,
        ])->save();
    }

    /**
     * Forfait (règlement du tournoi) : l'équipe forfait perd sur le score du forfait (3-0 par défaut).
     * Double forfait : 0-0, les deux perdent, sauf vainqueur désigné par l'organisation.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function declarerForfait(Rencontre $rencontre, string $qui, ?int $vainqueurId = null): void
    {
        self::verifierTournoiEnCours($rencontre);

        if (! in_array($qui, ['domicile', 'exterieur', 'double'], true)) {
            throw new RegleTournoiEnfreinte('Choisissez l’équipe qui déclare forfait.');
        }

        $equipes = [(int) $rencontre->equipe_domicile_id, (int) $rencontre->equipe_exterieur_id];

        if ($vainqueurId !== null && ! in_array($vainqueurId, $equipes, true)) {
            throw new RegleTournoiEnfreinte('Le vainqueur doit être l’une des deux équipes du match.');
        }

        $score = max(1, (int) ($rencontre->tournoi->score_forfait ?: 3));
        [$domicile, $exterieur] = match ($qui) {
            'domicile' => [0, $score],
            'exterieur' => [$score, 0],
            default => [0, 0],
        };

        $rencontre->forceFill([
            'forfait' => $qui,
            'forfait_vainqueur_id' => $qui === 'double' ? $vainqueurId : null,
            'score_domicile' => $domicile,
            'score_exterieur' => $exterieur,
            'statut' => StatutRencontre::Termine,
        ])->save();
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    private static function verifierTournoiOuvert(Rencontre $rencontre): void
    {
        if (in_array($rencontre->tournoi->statut, [StatutTournoi::Termine, StatutTournoi::Annule], true)) {
            throw new RegleTournoiEnfreinte('Le tournoi est '.mb_strtolower($rencontre->tournoi->statut->getLabel()).' : ses matchs ne changent plus.');
        }
    }

    /**
     * @throws RegleTournoiEnfreinte
     */
    private static function verifierTournoiEnCours(Rencontre $rencontre): void
    {
        self::verifierTournoiOuvert($rencontre);

        if ($rencontre->tournoi->statut !== StatutTournoi::EnCours) {
            throw new RegleTournoiEnfreinte('Démarrez d’abord le tournoi : les résultats se saisissent quand il est en cours.');
        }
    }
}
