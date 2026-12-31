> Texte extrait du document Word « Cahier des charges — Mondialito Sports SaaS » (9 décembre 2026). Les tableaux y sont aplatis : le document Word fait foi.

Cahier des charges — Mondialito Sports SaaS
Dec 9, 2026 · @SIDIBE
Contexte et objectif
Mondialito Sports devient une plateforme SaaS : chaque organisateur de tournoi ouvre son propre espace et y gère ses compétitions, ses équipes, sa billetterie et ses paiements Mobile Money, sans développeur.
Rapport avec la version 1.2. Ce document s'appuie sur le cahier des charges v1.2 (décembre 2026, 31 sections) et le confronte au code livré jusqu'au lot 87. Les règles de la v1.2 restent applicables ; ce document fixe ce qui manque, l'ordre de construction et les décisions encore ouvertes. En cas de contradiction, la v1.2 fait foi, sauf mention contraire.
Point de départ. La plateforme actuelle (mondialitosports.com) sert un seul organisateur, le Mondialito de Toumodi. Elle a été construite en 87 lots et couvre déjà tout le cycle d'un tournoi : inscription des équipes, effectifs et licences, tirage et poules, phase finale, gestion des matchs en direct, billetterie avec QR code, votes payants, paiements Wave et SasPay, notifications, carrières des joueurs. Elle tourne sur Laravel 13, Livewire 4 et Filament 5, chez LWS en hébergement mutualisé.
Objectif. Passer d'une installation pour un client à un produit unique servant des centaines d'organisateurs, avec :
une inscription en libre-service et un premier tournoi en ligne en moins de 30 minutes ;
les données de chaque organisateur isolées des autres ;
un abonnement et une commission sur les ventes qui financent la plateforme ;
une expérience pensée d'abord pour le téléphone, y compris sur réseau lent.
Cible. Organisateurs de tournois de football amateur en Côte d'Ivoire d'abord (maracanas, tournois de quartier, de vacances, inter-entreprises, scolaires), puis l'espace UEMOA. Les autres sports collectifs viennent ensuite, sur le même moteur de compétition.
Hors périmètre de la version 1. Application mobile native (l'application installable actuelle suffit), streaming vidéo, paris, ligues professionnelles.
Acteurs et rôles
Un compte est unique sur toute la plateforme ; ses rôles, eux, sont donnés par organisation. Une même personne peut être président d'équipe chez un organisateur et simple spectateur chez un autre.
Rôle
Portée
Ce qu'il fait
Ce qu'il ne peut pas faire
Super-administrateur
Plateforme
Valide les organisations, gère les offres, suit les paiements et la commission, suspend un compte, support
Modifier les résultats d'un tournoi sans trace
Propriétaire
Organisation
Crée l'organisation, paie l'abonnement, nomme le staff, configure paiements et marque
—
Administrateur
Organisation
Crée et règle les tournois, valide les équipes et les présidents, publie résultats, actualités, votes
Changer l'abonnement, retirer le propriétaire
Gestionnaire de match
Matchs confiés
Tient la feuille du match en direct : score, buteurs, cartons, tirs au but
Voir les paiements, modifier un autre match
Contrôleur
Événement
Scanne billets et licences à l'entrée
Tout le reste
Président d'équipe
Son équipe
Inscrit l'équipe, gère l'effectif (ajout, correction, photo, demande de retrait), obtient les licences, suit ses paiements
Supprimer un joueur sans accord, inscrire une équipe sans validation de sa demande
Joueur
Sa fiche
Consulte sa licence et sa carrière ; réclame sa fiche (version 2)
Modifier ses statistiques
Spectateur
Public
Suit les tournois, achète des billets, vote, reçoit les alertes
Inscrire une équipe, acheter une licence
Règles clés.
Tout nouveau compte est spectateur. Il devient président d'équipe en inscrivant sa première équipe, que l'administrateur valide (une seule validation, décidé en décembre 2026). Un compte refusé passe par une demande.
Un président ne supprime jamais un joueur : il demande son retrait avec un motif ; l'administrateur accepte ou refuse.
L'accès au back-office d'une organisation exige la double authentification pour propriétaire et administrateurs, dès l'ouverture de son premier tournoi.
Chaque action sensible (résultat modifié, paiement validé, joueur retiré, rôle changé) est inscrite dans un journal consultable par l'organisation.
Architecture multi-organisateurs
Une seule application et une seule base servent toutes les organisations ; chaque donnée porte son organisation et chaque requête est filtrée par elle, automatiquement.
architecture multi-organisateurs · 4 couches
L'adresse visitée désigne l'organisation active ; tout ce qui suit, de la page tournoi au paiement, ne voit que ses données.
Choix et règles.
Une base partagée avec une colonne organisation sur chaque table métier, plutôt qu'une base par client : une seule mise à jour pour tous, coût faible. Le filtre est appliqué par défaut au niveau des modèles ; l'oublier doit faire échouer les tests.
Adresses : nom.mondialitosports.com pour chaque organisation ; domaine propre (tournoi-exemple.ci) en offre Ligue, avec certificat HTTPS automatique.
Comptes : un compte par personne sur toute la plateforme ; rôles rattachés à une organisation. Les carrières des joueurs restent communes, pour suivre un joueur d'un organisateur à l'autre.
Marque : logo, couleurs, pages légales et adresse d'envoi des e-mails propres à chaque organisation.
Paiements : un sous-compte SasPay par organisation ; les webhooks indiquent l'organisation, contrôlée avant toute validation.
Modules fonctionnels
Les modules reprennent ce que la plateforme fait déjà pour Toumodi ; le travail du SaaS est de les rendre paramétrables par organisation, pas de les réinventer. « Existant » = livré dans les lots 1 à 87.
Module
Ce qu'il couvre
Règles à tenir
État
Organisation
Inscription de l'organisateur, profil, logo, couleurs, sous-domaine, pages légales, staff
Une organisation = un espace isolé ; nom de sous-domaine unique
À créer
Tournois
Création (formulaire, affiche ou fiche texte), formats : poules + phase finale, élimination directe, Challenge, personnalisé ; éditions passées et palmarès
Brouillon invisible du public ; nombre d'équipes, de qualifiés et système de repêchage fixés avant l'ouverture
Existant
Inscriptions d'équipes
Inscription par le président, frais d'inscription, validation, liste d'attente
Ouverte à tout compte non refusé ; une équipe par président et par tournoi ; place confirmée au paiement validé
Existant
Effectifs et licences
Joueurs (photo recadrée, poste, numéro, âge), licences offertes puis payantes, carte de licence QR
Plafond de joueurs par équipe ; 7 ans minimum ; numéro unique dans l'équipe ; joueur d'une équipe encore en lice refusé ailleurs ; retrait sur accord
Existant
Compétition
Tirage au sort, poules, classements, 8 systèmes d'affrontement après les poules, schéma du tableau expliqué, tirs au but
Deux équipes d'une même poule ne se croisent pas au premier tour final ; tableau complété à 2, 4, 8, 16 ou 32
Existant
Matchs en direct
Console du gestionnaire, fiche de match à cocher A4, buteurs obligatoires, joueur inconnu, résumé
Un match terminé ne se modifie que par l'administrateur, avec trace
Existant
Billetterie
Offres, billets nominatifs QR, contrôle à l'entrée par caméra
Un billet = une entrée ; jauge par offre ; billet annulé = place libérée
Existant
Votes
Votes gratuits ou payants (homme du match, meilleur joueur)
Une voix payante = un paiement validé
Existant
Paiements
SasPay (Wave, Orange, MTN, Moov) avec webhook ; Wave manuel avec justificatif lu automatiquement ; annulation par le client
Montant exact ; minimum 200 F ; aucune donnée de carte stockée ; argent encaissé sur le compte de l'organisateur (modèle A)
Existant, à rendre multi-comptes
Communication
E-mails, notifications push, suivi d'un tournoi, annonces, visuels de partage, affiche du calendrier
L'utilisateur choisit ses alertes ; journal des e-mails
Existant
Carrières
Sportif suivi d'un tournoi à l'autre, clubs, entraîneurs, bilans
Pas de fusion automatique de deux homonymes
Existant
Tableau de bord organisateur
Inscriptions, recettes, billets vendus, licences, demandes en attente
Chiffres de son organisation seulement
À créer
Console plateforme
Organisations, offres, commissions, reversements, support, santé du service
Super-administrateurs seulement, double authentification
À créer
Exigences de la v1.2 que le code ne couvre pas encore. Constat fait sur le dépôt au lot 87.
Exigence v1.2
Section v1.2
Situation dans le code
Organisations, membres, rôles par organisation, isolation organisation_id
5.1, 19
Absent : un simple nom d'organisation sur le tournoi, rôles globaux
Panneau Filament « organisateur » avec l'organisation comme tenant
19
Absent : un seul panneau d'administration
Demande d'accès organisateur, niveaux basique et vérifié, assistant de démarrage
20
Absent
Drapeaux de fonctionnalités par plateforme, organisation, offre
17
Absent (Pennant non installé)
Interface PaymentGateway, identifiants chiffrés par organisation, modèle A
21.1
Partiel : SasPay et Wave codés en dur pour un seul compte
Registre financier immuable : brut, frais, commission, net
21.2
Absent : paiements enregistrés, sans écritures comptables
Abonnements, offres, règles de commission datées
5.10
Absent
Identifiants publics ULID, jetons QR non devinables
18.2
Partiel : jetons QR aléatoires, identifiants séquentiels dans les adresses
Scores en temps réel (Reverb)
8
Partiel : rafraîchissement périodique des pages
Contrôle des billets hors ligne avec liste signée
22
Absent : contrôle connecté uniquement
Discipline : cumul de cartons, suspensions automatiques, réclamations
30.1
Absent : cartons saisis, sans suspension
Programmation en masse des matchs avec créneaux et terrains
28
Partiel : tirage et poules générés, horaires saisis à la main
Import Excel ou CSV des équipes et joueurs
23
Absent (seul l'import d'une fiche tournoi texte existe)
SMS transactionnels
5.11
Absent
Sponsors, mode TV, annuaire public des tournois, parrainage
5.12, 23, 30.4
Absents
Offres, abonnements et encaissement
Trois forfaits (décision du 25 décembre 2026). Le Gratuit est mis en avant : la plateforme sert d'abord le sport. Pro et Pro Max s'activent à la demande d'un organisateur.

| | Gratuit | Pro | Pro Max |
|---|---|---|---|
| Prix | 0 F | 75 000 F CFA par an | 100 000 F CFA par an |
| Tournois et équipes | Illimités | Illimités | Illimités |
| Membres du staff | 5 | 15 | Illimité |
| Fonctions | Toutes, sauf la marque blanche | Toutes | Toutes |
| Mention de la plateforme (pages, fiches, affiches, e-mails, messages) | Oui | Non | Non |
| Affiches automatiques : lancement, match, résultat, homme du match, tour terminé, programme, poules (chacune ou toutes ensemble), classement, tableau, champion | Oui | Oui | Oui |
| Modèles au choix pour chaque affiche | 3 | 5 | 5 |
| Affiches automatiques des partenaires et de remerciement | Non | Non | Oui |
| Fichier A4 pour l'imprimeur | Non | Non | Oui |
| Conceptions par l'équipe : tournoi, match, poules, résultat | Non | Oui | Oui |
| Conceptions par l'équipe : partenaires, mur des stars, remerciement | Non | Non | Oui |
| Coût d'impression | À la charge de l'organisateur | À la charge de l'organisateur | À la charge de l'organisateur |

Rien de cela n'est écrit dans le code : prix, limites, fonctions, mention, types d'affiches, nombre d'affiches par mois, conceptions par tournoi, codes promo et récompenses de parrainage se règlent dans la console.

Affiches automatiques. L'organisateur choisit un modèle du catalogue, un match et une photo dont il a l'accord ; la plateforme place le logo, les couleurs, la date, le lieu, les places et les partenaires. Les marges sont fixes, les couleurs viennent du logo, une information absente n'est jamais inventée. Avant de créer, il voit son affiche dessinée dans chaque modèle ; une galerie montre aussi tous les modèles avec des équipes d'exemple. La plateforme enrichit le catalogue depuis la console (nouveau fond du graphiste, types d'affiches et forfaits concernés).
Codes promo et parrainage. Un code donne une réduction en % ou en F CFA, des mois ou des conceptions offerts ; il peut porter le nom de son apporteur. Un parrain et son filleul reçoivent chacun une récompense, une seule fois.

Partenaires de la plateforme. Dans la console, la plateforme ajoute des partenaires et leurs offres aux organisateurs (détails, code, lien, dates, forfaits concernés). Chaque organisateur les retrouve dans « Avantages et parrainage », avec les promotions annoncées et son code de parrainage.
Encaissement.
Modèle A par défaut : chaque organisateur encaisse sur son propre compte SasPay ; ses identifiants sont enregistrés chiffrés dans son organisation. La plateforme ne détient jamais l'argent des organisateurs.
Modèle B ensuite (paiement fractionné avec commission automatique), dès qu'un prestataire agréé l'accepte ; il doit s'ajouter sans réécriture. Le modèle C (la plateforme encaisse puis reverse) est exclu sans avis juridique favorable.
En modèle A, la commission et l'abonnement sont facturés à l'organisateur chaque mois, à partir du registre financier, et payés en Mobile Money.
Portefeuille, en mode test seulement. Pour essayer le modèle C, un organisateur peut choisir un portefeuille d'essai : commission retenue à chaque vente, argent disponible après un délai, identité vérifiée une fois, puis retrait en Mobile Money traité dans la console. Aucun argent réel : le code le refuse en production tant que l'avis juridique et le prestataire agréé manquent.
Vente sans compte (décision du 25 décembre 2026, sur le modèle de Chariow). Un billet ou des voix payantes s'achètent avec un nom, un e-mail et un téléphone ; un lien secret ouvre l'achat, et un compte créé plus tard avec la même adresse confirmée le retrouve. Le vote gratuit demande toujours un compte (une voix par personne).
Codes de réduction et affiliés. L'organisateur crée ses codes (en % ou en F CFA, avec dates et nombre de commandes) et ses affiliés, qui gagnent une part de chaque vente faite avec leur lien ; il leur verse lui-même leurs gains.
Accord préalable (décision du 30 décembre 2026). Une nouvelle organisation attend l'accord de la plateforme ; la console peut rétablir l'ouverture immédiate, dans la limite de 3 par compte.
Pouvoirs de la plateforme. Le super-administrateur ouvre la fiche complète d'une organisation, corrige ses informations, change son propriétaire et son staff, ouvre ou ferme chaque fonction en dehors du forfait, bloque un compte et nomme un autre super-administrateur. Il peut entrer une heure dans l'espace d'une organisation comme administrateur : son entrée, sa sortie et chaque modification s'inscrivent dans le journal de l'organisation. Le contrat, l'encaissement, les retraits et l'identité restent au propriétaire.
Chaque vente produit des écritures immuables : brut = frais du prestataire + commission + net de l'organisateur. Une correction passe par une écriture inverse.
Frais et commission sont affichés avant le paiement, dans le prix tout compris.
Abonnement impayé : gestion suspendue après 7 jours de grâce ; pages publiques et historique restent consultables (v1.2, section 30.3).
Exigences non fonctionnelles
La plateforme doit marcher sur un téléphone Android d'entrée de gamme, en 3G, au bord d'un terrain. C'est le critère qui tranche les choix techniques.
Domaine
Exigence mesurable
Téléphone d'abord
Toutes les pages utilisables dès 360 px de large, sans défilement horizontal ; boutons d'au moins 44 px ; aucune action importante cachée sous la barre du bas
Navigateurs
Chrome Android des 4 dernières années, Safari iOS 15 et plus ; une fonction qui manque (recadrage, caméra) a toujours une solution de repli
Vitesse
Page publique affichée en moins de 2,5 s sur smartphone d'entrée de gamme en réseau mobile ; 95 % des requêtes en moins de 500 ms ; moins de 300 Ko transférés hors photos ; photos de joueurs à 480 px
Direct
Score et buts visibles par le public moins de 10 s après la saisie
Disponibilité
99,5 % par mois ; un jour de finale, 1 000 visiteurs simultanés sur un match en direct (objectif v1.2, à confirmer par test de charge)
Sécurité
Données d'une organisation invisibles des autres (vérifié par tests automatiques) ; double authentification pour le staff ; politique de sécurité du contenu (CSP) appliquée ; limitation des tentatives de connexion et d'inscription ; audit avant chaque version majeure
Paiements
Aucune donnée de carte stockée ; chaque paiement confirmé par le webhook signé du prestataire, jamais par le seul retour du navigateur
Données personnelles
Conformité à la loi ivoirienne n° 2013-450 et déclaration à l'ARTCI ; données des mineurs limitées au nécessaire ; export et suppression sur demande
Sauvegardes
Base sauvegardée chaque jour, 30 jours gardés, copie hors du serveur ; restauration testée chaque mois
Langue et monnaie
Français, F CFA ; textes prêts pour l'anglais (version 2)
Accessibilité
Contrastes et libellés conformes au niveau AA des WCAG 2.2 sur les parcours publics
Hébergement, déploiement et exploitation
Le SaaS quitte l'hébergement mutualisé pour un serveur géré où le code déployé est exactement celui de GitHub, contrôlé automatiquement après chaque mise en ligne.
Ce que l'exploitation actuelle a appris. Chez LWS, le dossier web htdocs était une copie du dossier public faite à l'installation. Le code PHP se mettait à jour, mais les styles et scripts restaient ceux d'environ le lot 53 : boutons cachés, recadrage des photos absent, sans erreur visible. Le terminal restreint, sans grep ni cp fiables, et le cache de l'hébergeur rendaient le diagnostic lent.
Exigences.
Serveur : VPS Linux, base d'étude 4 vCPU, 8 Go de RAM, 75 Go NVMe (v1.2, section 8), derrière Cloudflare pour le DNS, la protection et le cache des pages publiques, avec PHP 8.4, MySQL 8 ou PostgreSQL, Redis pour le cache, les files d'attente et le direct. Point de présence proche de l'Afrique de l'Ouest (Europe de l'Ouest au minimum).
Fichiers : photos, logos et justificatifs dans un stockage objet compatible S3, jamais dans le dossier du code.
Déploiement : chaque version passe par GitHub Actions (tests, build des styles et scripts), puis est déployée sans coupure. Plus aucun fichier construit (public/build) dans le dépôt.
Contrôle après déploiement : un script vérifie que le site en ligne sert la version et les fichiers attendus (empreinte du manifeste, page tournoi, paiement de test) ; en cas d'écart, alerte et retour à la version précédente.
Environnements : production, pré-production avec données fictives, et un environnement de démonstration remis à zéro chaque nuit pour les prospects.
Surveillance : erreurs applicatives remontées en temps réel, disponibilité testée chaque minute, file des e-mails et des webhooks de paiement suivie, alerte sur téléphone.
Fait dans le code (25 décembre 2026) : tout ce qui précède, sauf ce qui demande un choix : le serveur, le stockage S3, le prestataire SMS, et un service extérieur qui lit la page /sante chaque minute (seul à voir un serveur éteint).
Test de charge : la commande « charge:essayer » simule les 1 000 visiteurs. Elle reste à lancer sur le serveur choisi, depuis une autre machine ; une mesure sur un ordinateur de bureau ne prouve rien.
Support : formulaire de contact par organisation, WhatsApp pour l'urgence le jour d'un match, délai de réponse de 4 h ouvrées pour les offres payantes.
Feuille de route et critères d'acceptation
La construction suit six phases ; une phase ne démarre que lorsque la porte de la précédente est franchie. Les durées seront fixées à la fin du cadrage.
feuille de route · 6 phases, 5 portes
Tout est construit, puis activé module par module par les drapeaux de fonctionnalités (v1.2, section 17) : la facturation n'est allumée qu'en phase 5.
Risques et décisions à prendre
Trois décisions bloquent le démarrage : le statut juridique qui encaisse pour le compte des organisateurs, l'hébergeur, et les prix.
Risque
Conséquence
Parade
Encaisser pour des tiers sans cadre
Fonds bloqués par le prestataire, litige avec un organisateur
Modèle A : l'argent va directement à l'organisateur ; registre des montants dus ; contrat organisateur signé en ligne
Fuite de données entre organisations
Perte de confiance, sanction ARTCI
Filtre d'organisation appliqué par défaut à chaque requête ; tests automatiques d'isolation ; audit avant ouverture
Panne un jour de finale
Billets non contrôlés, scores absents
Contrôle hors ligne des billets déjà téléchargés ; serveur dimensionné pour les pics ; numéro d'urgence
Fonctions trop riches pour un petit organisateur
Abandon à la première utilisation
Assistant de création en 5 étapes ; réglages avancés repliés ; modèles de tournois prêts
Dépendance à un seul prestataire de paiement
Plus d'encaissement en cas de panne
Wave manuel avec justificatif conservé comme secours
Décisions attendues.
☐ Confirmation par SasPay du modèle A (un compte marchand par organisateur) et de ses frais ; calendrier du modèle B
☐ Hébergeur cible et budget mensuel
☐ Grille de prix et taux de commission, après entretiens avec 5 à 10 organisateurs
☐ Migration du Mondialito de Toumodi comme première organisation (données, sous-domaine ou domaine actuel)
☐ Nom commercial : « Mondialito Sports » pour la plateforme, ou un nom distinct du tournoi de Toumodi
