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
        self::verifierTableauModifiable($rencontre, horaireSeulement: true);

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
        self::verifierTableauModifiable($rencontre);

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
    public static function enregistrerScore(Rencontre $rencontre, int $domicile, int $exterieur, bool $terminer, ?int $tabDomicile = null, ?int $tabExterieur = null): void
    {
        self::verifierTournoiEnCours($rencontre);
        self::verifierTableauModifiable($rencontre);

        if ($rencontre->statut === StatutRencontre::Annule || $rencontre->forfait) {
            throw new RegleTournoiEnfreinte('Ce match est '.($rencontre->forfait ? 'perdu par forfait : annulez d’abord le forfait.' : 'annulé.'));
        }

        if ($domicile < 0 || $exterieur < 0 || $domicile > 99 || $exterieur > 99) {
            throw new RegleTournoiEnfreinte('Un score va de 0 à 99.');
        }

        $fin = $terminer || $rencontre->statut === StatutRencontre::Termine;
        $tirs = $rencontre->exigeVainqueur() && $domicile === $exterieur && $tabDomicile !== null && $tabExterieur !== null;

        if ($fin && $rencontre->exigeVainqueur() && $domicile === $exterieur && ! $rencontre->vainqueur_designe_id) {
            if (! $tirs) {
                throw new RegleTournoiEnfreinte('Match nul : indiquez le résultat des tirs au but (ou désignez le vainqueur).');
            }

            if ($tabDomicile === $tabExterieur) {
                throw new RegleTournoiEnfreinte('Les tirs au but doivent désigner un vainqueur.');
            }
        }

        $rencontre->forceFill([
            'score_domicile' => $domicile,
            'score_exterieur' => $exterieur,
            'tab_domicile' => $tirs ? $tabDomicile : null,
            'tab_exterieur' => $tirs ? $tabExterieur : null,
            'vainqueur_designe_id' => $domicile === $exterieur ? $rencontre->vainqueur_designe_id : null,
            'statut' => $fin ? StatutRencontre::Termine : StatutRencontre::EnCours,
        ])->save();
    }

    /**
     * Match du tableau resté nul (ou à corriger) : l'organisation désigne l'équipe qui passe.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function designerVainqueur(Rencontre $rencontre, int $equipeId): void
    {
        self::verifierTournoiEnCours($rencontre);
        self::verifierTableauModifiable($rencontre);

        if (! $rencontre->exigeVainqueur() || $rencontre->statut !== StatutRencontre::Termine) {
            throw new RegleTournoiEnfreinte('Seul un match terminé du tableau final peut recevoir un vainqueur désigné.');
        }

        if (! in_array($equipeId, [(int) $rencontre->equipe_domicile_id, (int) $rencontre->equipe_exterieur_id], true)) {
            throw new RegleTournoiEnfreinte('Le vainqueur doit être l’une des deux équipes du match.');
        }

        $rencontre->forceFill(['vainqueur_designe_id' => $equipeId])->save();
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

        if ($rencontre->exigeVainqueur()) {
            throw new RegleTournoiEnfreinte('Un match du tableau final ne s’annule pas : il doit désigner un vainqueur (déclarez un forfait si besoin).');
        }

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
        self::verifierTableauModifiable($rencontre);

        $rencontre->forceFill([
            'statut' => StatutRencontre::Planifie,
            'score_domicile' => null,
            'score_exterieur' => null,
            'forfait' => null,
            'forfait_vainqueur_id' => null,
            'motif_report' => null,
            'tab_domicile' => null,
            'tab_exterieur' => null,
            'vainqueur_designe_id' => null,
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
        self::verifierTableauModifiable($rencontre);

        if ($qui === 'double' && ! $vainqueurId && $rencontre->exigeVainqueur()) {
            throw new RegleTournoiEnfreinte('Ce match doit avoir un vainqueur : désignez l’équipe qui se qualifie.');
        }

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
     * Un match du tableau en brouillon attend sa publication ; une fois le tour suivant créé, ses résultats sont figés.
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function verifierTableauModifiable(Rencontre $rencontre, bool $horaireSeulement = false): void
    {
        if (! $rencontre->estDuTableau()) {
            return;
        }

        if (! $rencontre->est_publie && ! $horaireSeulement) {
            throw new RegleTournoiEnfreinte('Publiez d’abord le tableau final.');
        }

        $tourSuivantCree = $rencontre->tournoi->rencontres()->duTableau()->where('tour', '>', $rencontre->tour)->exists()
            || ($rencontre->numero === 'Finale' && $rencontre->tournoi->champion_id);

        if ($tourSuivantCree) {
            throw new RegleTournoiEnfreinte('Le tour suivant est déjà créé : ce résultat ne peut plus changer.');
        }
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
