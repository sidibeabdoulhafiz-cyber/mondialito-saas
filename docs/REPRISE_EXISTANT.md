# Reprise du code existant

Ce projet est **neuf** : il n'est pas une copie du dépôt `mondialitosports` (site du Mondialito de Toumodi).
On s'appuie sur ce code (lots 1 à 87) comme référence : sa manière de fonctionner, ses règles métier et,
quand c'est utile, des morceaux de code repris module par module, adaptés au multi-organisateurs.

Code de référence (local) : `Desktop/Mondialito/MondialitoSports`

## Règle de reprise

Un module repris doit, avant d'être fusionné :

1. porter la colonne `organisation_id` sur chaque table métier, avec le filtre par organisation appliqué par défaut ;
2. utiliser des identifiants publics ULID dans les adresses (pas d'identifiants séquentiels) ;
3. passer par l'interface de paiement commune (pas de prestataire codé en dur) ;
4. être livré avec ses tests, dont un test d'isolation entre deux organisations.

## Modules à reprendre (ordre indicatif)

| Module | Modèles de référence dans l'existant | Statut |
|---|---|---|
| Organisation, membres, rôles | — (créé dans ce projet) | Socle fait : rôles, filtre, sous-domaine, inscription |
| Tournois | `Tournoi`, `TypeTournoi`, `Phase`, `Parametre` | Lot T1 fait : paramétrage complet (5 formats, étapes et Challenge, tableau défini, règlement, tirage, inscriptions), page « Comment se joue ». Suite : lots T2 à T6 (voir REFERENCE_PARAMETRAGE_TOURNOI.md) |
| Inscriptions d'équipes | `Equipe`, `HistoriqueDemande` | Lot T2a fait : espace équipe (/espace), demande de présidence validée par l'organisation, inscription, validation, refus, disqualification. Import des équipes et joueurs (Excel .xlsx ou CSV, modèle à télécharger) fait. Liste des équipes inscrites en PDF faite (reprise de ListeEquipesPdf). Logo, paiement en ligne et e-mails : plus tard |
| Effectifs et licences | `Joueur`, `JoueurTournoi`, `Licence`, `CommandeLicence`, `Poste` | Lot T2b fait : effectif (ajout, correction, photo recadrée et réenregistrée, retrait avec accord de l'organisation, mercenaires), entraîneur. Effectif verrouillé quand le tournoi est fermé (brouillon, terminé, annulé), avec demande exceptionnelle du président accordée pour 24 h, 3 ou 7 jours (repris de Mondialito Sports 300a129). Licences offertes faites (numéro, attribution par l'organisation ou le président, état, carte publique avec QR code) ; la vente des licences supplémentaires attend le paiement en ligne. Carrières des joueurs et reprise d'anciens joueurs : plus tard |
| Compétition | `Tirage`, `Poule`, `Classement`, `Croisement`, `Qualification`, `DecisionQualification`, `Fixture` | Lots T3 et T4 faits : poules et tirage au sort (tracé), matchs de poule par journée, résultats et forfaits, classements expliqués (critères, confrontation directe, tirage au sort conservé). Lot T5 fait : qualifiés expliqués et places libres (meilleurs suivants), croisements (systèmes automatiques, tableau défini, libre), brouillon puis publication, tirs au but ou vainqueur désigné, tours suivants, 3e place, champion. Lot T6 fait : barrage des places libres (meilleur contre moins bon, jamais deux équipes de la même poule si un échange l'évite) ; chaque phase fige la précédente. Programmation en masse faite (jours, heures, terrains ; une équipe jamais deux fois à la même heure, au plus une fois par jour si demandé) |
| Matchs en direct | `FeuilleMatch`, `FicheCochee`, `EvenementMatch`, `But`, `Carton`, `Arbitre` | Lot T6 fait : feuille de match (buts, cartons, score qui suit les buts, saisie sans doublon, annulation motivée, journal, validation puis réouverture motivée), cartons dans le fair-play, meilleurs buteurs. Remplacements, incidents et suspensions faits (exclu = suspendu au match suivant de l'équipe, levée si le carton est annulé). Prise de main faite (un seul opérateur à la fois, 10 minutes renouvelées, reprise par l'administration). Cumul de jaunes fait (réglage du tournoi, absent de Mondialito Sports). Arbitres faits (liste de l'organisation, arbitre désigné sur chaque match). Feuille de match PDF faite (3 pages, reprise de FeuilleMatchPdf, sans licences pour l'instant). Fiche à cocher faite (impression et position des cases, reprise de FicheCocheePdf). Vérification de la fiche par photo faite (lecture dans le navigateur avec jsqr, comparaison avec les buts et cartons). Score en direct fait avec Reverb (cahier des charges ; Mondialito Sports rechargeait la page toutes les 30 s, gardé en secours si le direct est coupé). |
| Billetterie | `OffreBillet`, `CommandeBillet`, `Ticket` | À reprendre |
| Votes | `Vote`, `VoteCandidat`, `VoteParticipation` | Votes gratuits faits (une voix par compte garantie en base, ouverture et clôture, publication à partir de deux candidats, partage, résultats publics ou non, vote depuis l’espace équipe, page publique). Votes payants : avec le paiement en ligne ; photos des candidats : avec le design |
| Paiements | `Paiement` (SasPay, Wave) | À refaire en multi-comptes |
| Communication | `Actualite`, `Annonce`, `NotificationPush`, `AbonnementPush`, `EmailJournal` | Programme envoyé par e-mail aux présidents fait (après une programmation, la publication du tableau ou un tour suivant, ou sur demande ; reprise de Notifications et ProgrammeEquipe), journal des e-mails de l'organisation. Actualités faites (rédaction en Markdown, publication programmée, à la une, catégories, pages publiques). Annonces et sponsors faits (emplacements, période, clics comptés ; forfait Pro Max). Visuels de partage des matchs faits (miniature de lien et affiche aux couleurs de l'organisation, bouton WhatsApp). Alertes Web Push faites (sujets choisis par le visiteur, suivi d'un tournoi, alertes automatiques : article, coup d'envoi, but, carton, score final, inscriptions ; envoi manuel et historique). Affiche du calendrier des poules faite (image A4 et PDF, envoi aux présidents). Visuels des actualités faits (miniature de partage et affiche) |
| Contact | `DemandeContact`, `HistoriqueDemande` | Fait par organisation : formulaire public avec référence et accusé de réception, alerte à l'organisation, suivi par le staff (statut, notes, réponses par e-mail), WhatsApp d'urgence. Pièces jointes : à reprendre |
| Carrières | `Sportif`, `Club`, `Entraineur`, `Distinction` | Carrières des joueurs et clubs faits, communs à toutes les organisations (rattachement prudent, pages publiques et bilans, fusion et détachement par la plateforme). Bilans des entraîneurs et des présidents faits (même fiche d'entraîneur pour le même président ou le même club, homonymes séparés). |
| Tableau de bord organisateur | — | Fait : ce qui attend l'organisation (inscriptions, présidences, retraits, matchs du jour, licences). Recettes et billets : avec le paiement en ligne |
| Console plateforme | — | Organisations (validation, suspension, forfait) et forfaits faits. Commissions et reversements : avec le paiement en ligne |
