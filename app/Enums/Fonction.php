<?php

namespace App\Enums;

/**
 * Les 20 fonctions de la plateforme (cahier des charges, offres et abonnements). Le catalogue vit dans le code ;
 * quel forfait donne quoi se règle dans la console plateforme, jamais ici.
 */
enum Fonction: string
{
    case PagePublique = 'page-publique';
    case CreationTournoi = 'creation-tournoi';
    case InscriptionEquipes = 'inscription-equipes';
    case Effectifs = 'effectifs';
    case TirageEtPoules = 'tirage-et-poules';
    case Programmation = 'programmation';
    case FeuilleDeMatch = 'feuille-de-match';
    case Classements = 'classements';
    case PhaseFinale = 'phase-finale';
    case Licences = 'licences';
    case VotesGratuits = 'votes-gratuits';
    case Notifications = 'notifications';
    case PartageWhatsapp = 'partage-whatsapp';
    case Palmares = 'palmares';
    case PaiementEnLigne = 'paiement-en-ligne';
    case Billetterie = 'billetterie';
    case VotesPayants = 'votes-payants';
    case Recettes = 'recettes';
    case MarqueBlanche = 'marque-blanche';
    case GrandsOrganisateurs = 'grands-organisateurs';

    public function libelle(): string
    {
        return match ($this) {
            self::PagePublique => 'Page publique du tournoi',
            self::CreationTournoi => 'Création de tournoi, tous formats',
            self::InscriptionEquipes => 'Inscription des équipes',
            self::Effectifs => 'Effectifs et fiches joueurs avec photo',
            self::TirageEtPoules => 'Tirage au sort et poules',
            self::Programmation => 'Programmation des matchs',
            self::FeuilleDeMatch => 'Scores, feuille de match, buteurs, cartons',
            self::Classements => 'Classements et statistiques',
            self::PhaseFinale => 'Phase finale et tableau',
            self::Licences => 'Licences avec QR code, délivrées gratuitement',
            self::VotesGratuits => 'Votes gratuits',
            self::Notifications => 'Notifications dans l’application et par e-mail',
            self::PartageWhatsapp => 'Partage WhatsApp et visuels prêts à publier',
            self::Palmares => 'Palmarès, historique et carrières des joueurs',
            self::PaiementEnLigne => 'Paiement en ligne des inscriptions et licences',
            self::Billetterie => 'Billetterie QR et contrôle à l’entrée',
            self::VotesPayants => 'Votes payants',
            self::Recettes => 'Tableau de bord des recettes et exports',
            self::MarqueBlanche => 'Marque blanche : logo seul, domaine propre, sans mention de la plateforme',
            self::GrandsOrganisateurs => 'Circuits multi-tournois, mode TV, SMS, sponsors',
        };
    }

    /**
     * Nom du drapeau Pennant.
     */
    public function drapeau(): string
    {
        return 'fonction:'.$this->value;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $fonction): array => [$fonction->value => $fonction->libelle()])->all();
    }
}
