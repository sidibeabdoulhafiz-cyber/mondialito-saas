<?php

namespace App\Support\Tournois;

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Arbitre;
use App\Models\EvenementRencontre;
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

    /**
     * Date, terrain et, si donné, arbitre (false : on ne touche pas à l'arbitre).
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function programmer(Rencontre $rencontre, mixed $dateHeure, ?string $terrain, int|false|null $arbitreId = false): void
    {
        $rencontre->tournoi->organisation->exigerLaFonction(Fonction::Programmation);
        self::verifierTournoiOuvert($rencontre);
        self::verifierPhaseModifiable($rencontre, horaireSeulement: true);

        $rencontre->fill(['date_heure' => $dateHeure, 'terrain' => filled($terrain) ? trim($terrain) : null]);

        if ($arbitreId !== false) {
            if ($arbitreId !== null && ! Arbitre::query()->actifs()->whereKey($arbitreId)->exists()) {
                throw new RegleTournoiEnfreinte('Choisissez un arbitre disponible de l’organisation.');
            }

            $rencontre->arbitre_id = $arbitreId;
        }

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
        self::verifierPhaseModifiable($rencontre);

        if (! in_array($rencontre->statut, [StatutRencontre::Planifie, StatutRencontre::Reporte], true)) {
            throw new RegleTournoiEnfreinte('Ce match ne peut pas commencer : il est '.mb_strtolower($rencontre->statut->getLabel()).'.');
        }

        $rencontre->forceFill(['statut' => StatutRencontre::EnCours, 'score_domicile' => 0, 'score_exterieur' => 0])->save();
        EvenementRencontre::noter($rencontre, 'debut');
    }

    /**
     * Score en direct, ou score final quand $terminer est vrai. Corriger un match terminé reste possible.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function enregistrerScore(Rencontre $rencontre, int $domicile, int $exterieur, bool $terminer, ?int $tabDomicile = null, ?int $tabExterieur = null): void
    {
        self::verifierTournoiEnCours($rencontre);
        self::verifierPhaseModifiable($rencontre);

        if ($rencontre->statut === StatutRencontre::Annule || $rencontre->forfait) {
            throw new RegleTournoiEnfreinte('Ce match est '.($rencontre->forfait ? 'perdu par forfait : annulez d’abord le forfait.' : 'annulé.'));
        }

        if ($domicile < 0 || $exterieur < 0 || $domicile > 99 || $exterieur > 99) {
            throw new RegleTournoiEnfreinte('Un score va de 0 à 99.');
        }

        $buts = FeuilleDeMatch::scoreDesButs($rencontre);

        if ($buts !== null && $buts !== [$domicile, $exterieur]) {
            throw new RegleTournoiEnfreinte('Le score suit la feuille de match ('.$buts[0].' – '.$buts[1].') : corrigez les buts.');
        }

        $dejaTermine = $rencontre->statut === StatutRencontre::Termine;
        $fin = $terminer || $dejaTermine;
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

        if ($fin && ! $dejaTermine) {
            EvenementRencontre::noter($rencontre, 'fin', ['details' => $rencontre->score()]);
        }
    }

    /**
     * Match du tableau resté nul (ou à corriger) : l'organisation désigne l'équipe qui passe.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function designerVainqueur(Rencontre $rencontre, int $equipeId): void
    {
        self::verifierTournoiEnCours($rencontre);
        self::verifierPhaseModifiable($rencontre);

        if (! $rencontre->exigeVainqueur() || $rencontre->statut !== StatutRencontre::Termine) {
            throw new RegleTournoiEnfreinte('Seul un match terminé du tableau final ou d’un barrage peut recevoir un vainqueur désigné.');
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
            throw new RegleTournoiEnfreinte($rencontre->libellePhase().' : ce match ne s’annule pas, il doit désigner un vainqueur (déclarez un forfait si besoin).');
        }

        self::verifierPhaseModifiable($rencontre);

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
        self::verifierPhaseModifiable($rencontre);

        if (FeuilleDeMatch::aDesSaisies($rencontre)) {
            throw new RegleTournoiEnfreinte('Des buts ou des cartons sont inscrits sur la feuille de match : annulez-les d’abord.');
        }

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

        EvenementRencontre::noter($rencontre, 'remise');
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
        self::verifierPhaseModifiable($rencontre);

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

        EvenementRencontre::noter($rencontre, 'forfait', ['details' => $rencontre->texteForfait()]);
    }

    /**
     * Toute saisie sur un match (score, buts, cartons) : tournoi en cours, phase non figée, feuille non validée.
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function verifierModifiable(Rencontre $rencontre): void
    {
        self::verifierTournoiEnCours($rencontre);
        self::verifierPhaseModifiable($rencontre);
    }

    /**
     * Chaque phase fige la précédente : un match de poule ne change plus une fois les barrages ou le tableau créés,
     * un barrage une fois le tableau préparé. Un match du tableau en brouillon attend sa publication ; une fois le
     * tour suivant créé, ses résultats sont figés. L'horaire, lui, peut toujours être réglé.
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function verifierPhaseModifiable(Rencontre $rencontre, bool $horaireSeulement = false): void
    {
        if (! $horaireSeulement) {
            PriseDeMain::verifierLibre($rencontre);
        }

        $tournoi = $rencontre->tournoi;

        if (! $horaireSeulement && FeuilleDeMatch::estValidee($rencontre)) {
            throw new RegleTournoiEnfreinte('La feuille de ce match est validée : rouvrez-la pour corriger.');
        }

        if ($rencontre->estDePoule()) {
            if (! $horaireSeulement && $tournoi->rencontres()->where('phase', '!=', Rencontre::PHASE_GROUPES)->exists()) {
                throw new RegleTournoiEnfreinte('La phase finale est commencée (barrages ou tableau) : supprimez-la pour corriger un match de poule.');
            }

            return;
        }

        if ($rencontre->estDuBarrage()) {
            if (! $horaireSeulement && $tournoi->rencontres()->duTableau()->exists()) {
                throw new RegleTournoiEnfreinte('Le tableau final est préparé : ce barrage ne peut plus changer.');
            }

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
        $rencontre->tournoi->organisation->exigerLaFonction(Fonction::FeuilleDeMatch);
        self::verifierTournoiOuvert($rencontre);

        if ($rencontre->tournoi->statut !== StatutTournoi::EnCours) {
            throw new RegleTournoiEnfreinte('Démarrez d’abord le tournoi : les résultats se saisissent quand il est en cours.');
        }
    }
}
