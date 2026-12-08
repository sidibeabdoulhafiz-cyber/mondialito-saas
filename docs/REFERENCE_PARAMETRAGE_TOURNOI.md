# Paramétrage d'un tournoi : référence complète (Mondialito Sports)

> **Copie de référence** du document écrit dans le dépôt `mondialitosports` (docs/PARAMETRAGE_TOURNOI.md, commit `1feb0c0`). Il décrit l'existant à reprendre dans le SaaS ; il ne se modifie pas ici.

> **Objet.** Ce document décrit, à partir du code réel du dépôt, **tout ce qui se règle sur un tournoi** et **tout ce
> que la plateforme en fait** : champs, formats, modes, règles de compétition, tirages, cycle de vie, validations et
> messages, liens avec les autres modules, fichiers et classes, pièges et bugs déjà corrigés. Il doit permettre de
> reprendre l'intégralité de ces paramètres dans la future version SaaS.
>
> **Méthode.** Rien n'est inventé. Chaque affirmation renvoie à un fichier. Quand le code est ambigu, incomplet ou
> contradictoire, le point est signalé **« Question ouverte »** (récapitulées au § 12).
>
> **État du code décrit.** Branche `main`, commit `1feb0c0` (décembre 2026), lots 1 à 88 de
> `IMPLEMENTATION_PROGRESS.md`.
>
> **Conventions.**
> - `tournois.xxx` : colonne de la table `tournois`.
> - « Formulaire » : formulaire d'administration Filament du tournoi, `app/Filament/Resources/Tournois/TournoiResource.php`.
> - « Défaut formulaire » : valeur proposée à la création. « Défaut base » : valeur par défaut de la colonne (migrations).
> - Les textes entre « » sont **copiés tels quels** du code (libellés, aides, messages d'erreur).

---

## Sommaire

1. [Vue d'ensemble et modèle de données](#1-vue-densemble-et-modèle-de-données)
2. [Tous les champs de paramétrage](#2-tous-les-champs-de-paramétrage)
3. [Formats et modes de compétition](#3-formats-et-modes-de-compétition)
4. [Règles de compétition](#4-règles-de-compétition)
5. [Tirages au sort](#5-tirages-au-sort)
6. [Cycle de vie du tournoi](#6-cycle-de-vie-du-tournoi)
7. [Validations et messages d'erreur (textes exacts)](#7-validations-et-messages-derreur-textes-exacts)
8. [Liens avec les autres modules](#8-liens-avec-les-autres-modules)
9. [Fichiers et classes](#9-fichiers-et-classes)
10. [Cas particuliers et pièges](#10-cas-particuliers-et-pièges)
11. [Bugs déjà corrigés (à ne pas réintroduire)](#11-bugs-déjà-corrigés-à-ne-pas-réintroduire)
12. [Questions ouvertes](#12-questions-ouvertes)

---

## 1. Vue d'ensemble et modèle de données

### 1.1 Trois familles de déroulement

| Famille | `format_competition` | `mode_elimination` | Méthodes du modèle `Tournoi` vraies |
| --- | --- | --- | --- |
| Poules puis phase finale | `poules` | (ignoré) | aucune des trois |
| Élimination directe classique (tableau fixe) | `elimination` | `tableau` | `estElimination()` |
| Élimination tour par tour | `elimination` | `tour_par_tour` | `estElimination()`, `estParTours()` |
| Format Challenge | `elimination` | `challenge` | `estElimination()`, `estParTours()`, `estParEtapes()` |
| Format personnalisé (par étapes) | `elimination` | `personnalise` | `estElimination()`, `estParTours()`, `estParEtapes()` |

Source : `app/Models/Tournoi.php`, méthodes `estElimination()`, `estParTours()`, `estParEtapes()`.

En format **poules**, le premier tour du tableau final se compose selon `systeme_croisement` (9 systèmes, dont le
**tableau défini par l'organisation**, § 3.7) et les places libres selon `choix_derniere_equipe` (7 systèmes, § 4.6).

### 1.2 Tables concernées

| Table | Rôle pour le paramétrage | Modèle |
| --- | --- | --- |
| `tournois` | Tous les réglages (§ 2) | `App\Models\Tournoi` |
| `phases` | Une phase = phase de groupes, un tour du tableau, une étape. Colonnes utiles : `type` (enum `TypePhase`), `nom`, `ordre`, `statut` (`en_attente`, `en_cours`, `termine`), `type_croisement`, `numero_tour` (tours du moteur), `regles` (JSON : copie des règles appliquées, `brouillon`, `selection`) | `App\Models\Phase` |
| `poules` | Poules nommées « Poule A », « Poule B »… | `App\Models\Poule` |
| `equipes` | `statut` (enum `StatutEquipe`), `poule_id`, `tete_de_serie` (1 = meilleure) | `App\Models\Equipe` |
| `fixtures` | Matchs. Colonnes utiles : `phase_id`, `poule_id`, scores, `tab_domicile`/`tab_exterieur` (tirs au but), `est_barrage`, `forfait` (`domicile`, `exterieur`, `double`), `forfait_vainqueur_id`, `est_publie` | `App\Models\Fixture` |
| `croisements` | Duels d'un tour : `equipe1_id`, `equipe2_id` (null = exemption), `gagnant_id`, `position_croisement`, `fixture_id` | `App\Models\Croisement` |
| `classements` | Classement d'une poule, avec `explication` (« Devant X : … ») | `App\Models\Classement` |
| `qualifications` | Qualifiés après les poules : `rang`, `poule_id`, `type` (`direct`, valeur du système, `admin_choix`, `barrage`) | `App\Models\Qualification` |
| `tirages` | Tirages du moteur (tour par tour, étapes) : `numero_tour`, `statut` (`brouillon`, `publie`, `remplace`, `abandonne`), `methode`, `resultat` (JSON), `motif`, `remplace_id`, `prepare_par`, `publie_par`, `publie_at` | `App\Models\Tirage` |
| `decisions_qualification` | Décision par équipe et par phase (unique `phase_id` + `equipe_id`) avec `explication` (255 car.) | `App\Models\DecisionQualification` |
| `journal_competition` | Journal d'audit : `action` (40 car.), `details` | `App\Models\JournalCompetition` |
| `distinctions` | Palmarès : `type` (`champion`, `finaliste`, `troisieme`, `meilleur_buteur`, `meilleur_joueur`, `meilleur_gardien`, `fair_play`, `autre`), statut proposée/validée | `App\Models\Distinction` |

Valeurs de `decisions_qualification.decision` réellement écrites par le code (`app/Services/Competition/Moteur.php`) :
`qualifiee`, `eliminee`, `exemptee`, `repechee`, `champion`, `protegee`, `troisieme`, `quatrieme`. Le commentaire de la
migration `2026_12_01_150000` n'en cite que cinq (la colonne est un `string(20)`, donc sans contrainte).

---

## 2. Tous les champs de paramétrage

Formulaire en deux colonnes : à gauche les sections Présentation, Format sportif, Règlement de la compétition,
Historique et palmarès, Tirage au sort, Inscriptions ; à droite Statut, Appartenance, Images. À la création, un bloc
« lecture d'affiche » (`filament.tournois.lecture-affiche`, `App\Support\LectureAffiche`) peut pré-remplir le
formulaire à partir d'une image ou d'un PDF (lot 80).

### 2.1 Section « Présentation »

| Champ technique | Libellé | Type | Valeurs / bornes | Défaut | Visibilité / obligation | Rôle |
| --- | --- | --- | --- | --- | --- | --- |
| `nom` | « Nom du tournoi » | texte | max 255 ; exemple « Ex. : Mondialito Toumodi 2027 » | — | obligatoire | Nom affiché partout ; sert à fabriquer le `slug` |
| `description` | « Description » | zone de texte (3 lignes) | max 300 | — | obligatoire | Aide : « Deux ou trois phrases : affichées sur la page Tournois et partagées sur les réseaux. » |
| `type_tournoi_id` | « Discipline / format » | liste (relation `typeTournoi`, recherche) | table `type_tournois` (`nom`, `format`, `description`) | — | obligatoire | Discipline affichée ; **n'agit pas sur le moteur** (voir Q1) |
| `ville_id` | Ville (composant `ChampVille`) | liste | table `villes` | — | obligatoire | Lieu |
| `date_debut` | « Début » | date (j/m/A) | — | — | obligatoire | Début ; un changement déclenche « Reporté / Avancé » (§ 6.5) |
| `date_fin` | « Fin » | date | `afterOrEqual('date_debut')` | — | obligatoire | Fin |
| `motif_report` | « Motif du changement de dates (facultatif) » | texte | max 255 | — | **modification seulement** | Motif affiché avec « Reporté » / « Avancé » |

Aide de `motif_report` : si un changement existe, « Affiché sur le site : « … » » ; sinon « Si vous changez la date de
début, le site affiche « Reporté » ou « Avancé » avec ce motif. »

### 2.2 Section « Format sportif »

Description de la section : « Poules puis tableau final, ou élimination directe dès le premier tour. »

| Champ technique | Libellé | Type | Valeurs / bornes | Défaut formulaire / base | Visibilité / obligation | Rôle |
| --- | --- | --- | --- | --- | --- | --- |
| `format_competition` | « Format de la compétition » | boutons à bascule | `poules` « Poules puis phase finale », `elimination` « Élimination directe (sans poules) » | `poules` / `poules` | obligatoire ; **désactivé** dès qu'une poule ou un croisement existe | Choix de la famille |
| `max_equipe` (élimination) | « Équipes au maximum » | nombre | 2 à 64 | 16 / 16 | si `elimination` ; obligatoire | Taille prévue ; sert à l'aperçu, à la validation des étapes et aux inscriptions |
| (aperçu) | — | texte calculé | — | — | si `elimination` | « Aperçu : tableau de {taille} places, premier tour : {nom}, {matchs} matchs au total. » + « S’il y a {n} équipes, {x} tête(s) de série passent directement au 2e tour. » |
| `regles_elimination` | « Règles affichées sur le site avant le début » | zone de texte (5 lignes) | max 3000 | vide | si `elimination` | Texte libre ; vide = règles standard générées (§ 4.10). Aide : « Laissez vide pour afficher les règles standard ci-dessus. » |
| `max_equipe` (poules) | « Équipes au maximum » | nombre | min 2 (pas de maximum) | 16 / 16 | si `poules` ; obligatoire | Nombre de poules prévu = ⌈max_equipe / max_equipe_poule⌉ ; plafond d'inscriptions |
| `max_equipe_poule` | « Équipes par poule » | nombre | min 2 | 4 / 4 | si `poules` ; obligatoire | Taille prévue d'une poule ; **plafond strict** d'une poule (§ 7.4) |
| `nbr_equipe_qualifie_poule` | « Qualifiés par poule » | nombre | 1 à 4 | **2 / 3** (voir Q2) | si `poules` ; obligatoire | Les N premiers de chaque poule sont qualifiés directement |
| `choix_derniere_equipe` | « Places libres du tableau final : comment les attribuer » | liste (enum `ChoixDerniereEquipe`) | 7 valeurs (§ 4.6) | `best4e` / `best4e` | si `poules` ; obligatoire | Comment compléter le tableau à 2, 4, 8, 16, 32 |
| `systeme_croisement` | « Affrontements après les poules (premier tour du tableau final) » | liste (enum `SystemeCroisement`) | 9 valeurs (§ 4.7) | `rotation` / `rotation` | si `poules` ; obligatoire | Composition du premier tour |
| `tableau_final.premier` | « Premier tour du tableau final (duels) » | texte | exemple « 1A-2B, 1B-2A, 1C-2D, 1D-2C » | vide | si `poules` **et** `systeme_croisement = personnalise` | Duels du premier tour par codes de places |
| `tableau_final.suivants` | « Tours suivants (vainqueurs) » | répéteur de textes `paires` (exemple « 1-3, 2-4 ») | chaque ligne obligatoire | 0 ligne | idem | Appariement des vainqueurs à chaque tour |
| (aperçu) | — | texte calculé | — | — | si `poules` | « Aperçu : {p} poule(s) de {n}, {q} qualifié(s) direct(s), tableau de {places}, premier tour : {tour}. » + « {l} place(s) libre(s) à attribuer selon le système choisi ci-dessus. » |

Aides :
- `tableau_final.premier` : « Dans l’ordre des matchs : le 1er duel est QF1, le 2e QF2… « 1A » = 1er de la poule A, « 2B » = 2e de la poule B, « R1 » = 1er repêché. »
- `tableau_final.suivants` : « « 1-3, 2-4 » : vainqueur du match 1 contre vainqueur du match 3, vainqueur du 2 contre vainqueur du 4. Dernier tour : « 1-2 » (finale). »
- Action d'aide « Charger un modèle » : 4 poules, 2 poules ou 8 poules (constantes `TableauPersonnalise::MODELE_4_POULES`, `MODELE_2_POULES`, `MODELE_8_POULES`).
- Vérification en direct : « Tableau valable. » suivi du tableau, ou « À corriger : … ».

Aides dynamiques de `choix_derniere_equipe` et `systeme_croisement` : le texte `explication()` de la valeur choisie
(cités aux § 4.6 et 4.7).

### 2.3 Section « Règlement de la compétition »

Description : « Départage des égalités, matchs nuls, nombre impair d’équipes. Ces règles sont publiées sur la page
« Comment se joue le tournoi » avant le premier match. » Section repliable.

| Champ technique | Libellé | Type | Valeurs | Défaut formulaire / base | Visibilité / obligation | Rôle |
| --- | --- | --- | --- | --- | --- | --- |
| `mode_elimination` | « Tournoi sans poules : format » | boutons à bascule | `tableau` « Élimination directe classique », `tour_par_tour` « Tour par tour (24 → 12 → 6 → 3…) », `challenge` « Format Challenge », `personnalise` « Format personnalisé » | `tableau` / `tableau` | si `elimination` ; **désactivé** dès qu'un croisement existe | Déroulement de l'élimination. Choisir `challenge` charge le modèle si `etapes` est vide |
| `regle_impair` | « Nombre impair d’équipes à un tour » | liste (`Regles::IMPAIRS`) | `exemption_tirage`, `exemption_criteres`, `repechage` | `exemption_tirage` / `exemption_tirage` | si `elimination` **et** `tour_par_tour` | Que faire d'un nombre impair (§ 4.4) |
| `etapes` | « Étapes de la compétition, dans l’ordre » | répéteur (max 10, réordonnable, repliable) | voir tableau 2.3 bis | vide (rempli par le modèle Challenge) | si `elimination` et `challenge`/`personnalise` ; **désactivé** dès qu'un tirage est publié | Description complète du parcours (§ 3.5, 3.6) |
| `petite_finale` | « Match pour la 3e place (entre les perdants des demi-finales) » | interrupteur | oui / non | non / `false` | si `challenge`/`personnalise` | Crée le match pour la 3e place avec la finale |
| (vérification) | — | texte calculé, vert ou rouge | — | — | si `challenge`/`personnalise` | « Vérifié pour N équipes : … » ou « À corriger pour N équipes : … » |
| `regle_nul` | « Match nul en élimination directe » | liste (`Regles::NULS`) | `tirs_au_but`, `prolongations_tab`, `criteres` | `tirs_au_but` / `tirs_au_but` | toujours visible | Comment trancher un nul (§ 4.5) |
| `criteres` | « Critères de départage (règle générale), dans l’ordre » | répéteur simple de listes, sans doublon, réordonnable | 8 critères (§ 4.1) | `Criteres::DEFAUT` / `null` | toujours visible ; max 8 | Ordre de départage général |
| `bareme_fair_play.jaune` | « Fair-play : carton jaune » | nombre entier | 0 à 20 | 1 | toujours | Points de pénalité |
| `bareme_fair_play.jaune_rouge` | « 2e jaune (exclusion) » | nombre entier | 0 à 20 | 3 | toujours | Points de pénalité |
| `bareme_fair_play.rouge` | « Carton rouge direct » | nombre entier | 0 à 20 | 3 | toujours | Points de pénalité |
| `regles_phases` | « Règles particulières par phase (facultatif) » | répéteur (max 12, 0 par défaut) | `phase`, `mode`, `criteres` | vide | toujours | Règles propres à une phase (§ 4.3) |

Aides :
- `mode_elimination` : « Classique : un tableau fixe avec têtes de série. Tour par tour : un tirage entre les qualifiées à chaque tour. Challenge : 1er tour, les meilleures qualifiées directement pour les quarts, les autres en barrages. Personnalisé : vous construisez les étapes. »
- `regle_impair` : « Exemple : 3 équipes restantes. Jamais d’équipe inventée ni de match impossible. »
- `regle_nul` : « Les critères (attaque, défense, fair-play…) ne décident d’un match que si vous choisissez la 3e option. »
- `criteres` : « Si deux équipes sont à égalité sur le 1er critère, le 2e est examiné, et ainsi de suite. En poule, les points passent toujours d’abord. Terminez par « Tirage au sort » pour qu’il n’y ait jamais d’égalité parfaite. »
- `regles_phases` : « Exemple : 1er tour → meilleure attaque ; 2e tour → fair-play. Ces critères servent à classer les équipes de la phase (exemption, repêchage, égalités) et remplacent ou complètent la règle générale. »
- Action d'aide sur `etapes` : « Charger le modèle Challenge (24 équipes) », confirmation : « Remplace les étapes par le modèle Challenge prévu pour 24 équipes : 1er tour, 4 qualifiées directement, barrages, quarts protégés, demi-finales 1-4 et 2-3, finale. »

#### 2.3 bis Champs d'une étape (`etapes[]`)

| Clé | Libellé | Type | Valeurs | Défaut | Visibilité | Normalisation (`Etapes::normaliser`) |
| --- | --- | --- | --- | --- | --- | --- |
| `nom` | « Nom » | texte, max 60 | — | — | obligatoire | vide → « Étape » |
| `type` | « Type de phase » | liste `Etapes::TYPES` | `auto` « Automatique (selon le nombre d’équipes) », `tour`, `barrage` « Barrages », `huitieme_finale`, `quart_finale`, `demi_finale`, `finale` | `auto` | toujours | valeur inconnue → `auto` |
| `appariement` | « Confrontations » | liste `Etapes::APPARIEMENTS` | `tirage` « Tirage au sort intégral », `tirage_protege` « Tirage avec protection (deux protégées ne se rencontrent pas) », `tableau` « Tableau fixe (paires à partir des matchs précédents) » | `tirage` | obligatoire | inconnu → `tirage` |
| `entrantes` | « Équipes qui jouent cette étape » | cases à cocher `Etapes::ENTRANTES` | `inscrites` « Équipes inscrites », `vainqueurs` « Vainqueurs de l’étape précédente », `protegees` « Équipes qualifiées directement (protégées) », `perdants` « Perdants de l’étape précédente » | — | obligatoire | valeurs inconnues retirées |
| `paires` | « Paires du tableau fixe » (exemple « 1-4, 2-3 ») | texte | — | — | si `appariement = tableau` | `trim` |
| `qualification_directe` | « Après cette étape, les meilleurs vainqueurs sont qualifiés directement (protégés) » | interrupteur | — | non | toujours | booléen |
| `nombre_directes` | « Combien » | entier | 1 à 32 | 4 | si qualification directe | `max(0, …)` |
| `performances` | « Performances prises en compte » | liste | `etape` « Cette étape seulement », `cumul` « Tous les matchs joués » | `etape` | si qualification directe | autre → `etape` |
| `dernier_recours` | « Si égalité parfaite » | liste | `tirage_au_sort` « Tirage au sort », `aucun` « Aucun (ordre d’inscription) » | `tirage_au_sort` | si qualification directe | autre → `tirage_au_sort` |
| `criteres_directes` | « Critères de sélection, dans l’ordre choisi » | liste multiple (critères § 4.1) | — | vide (→ `Criteres::DEFAUT`) | si qualification directe | `Criteres::nettoyer` |

Aide de `paires` : « « 1-4 » = vainqueur du match 1 contre vainqueur du match 4 de l’étape précédente. »

#### 2.3 ter Champs d'une règle de phase (`regles_phases[]`)

| Clé | Libellé | Valeurs | Défaut |
| --- | --- | --- | --- |
| `phase` | « Phase » (obligatoire) | `groupes` « Phase de groupes », `tour_1` à `tour_5` « 1er tour »…« 5e tour », `huitieme_finale`, `quart_finale`, `demi_finale`, `barrage`, `finale` | — |
| `mode` | « Cette phase » (obligatoire) | `Regles::MODES` : `herite` « Hérite des règles générales », `propres` « Ses propres critères », `combinees` « Ses critères, puis les règles générales » | `propres` |
| `criteres` | « Ses critères, dans l’ordre choisi » | liste multiple de critères | visible si `mode ≠ herite` |

Les clés `trente_deuxieme_finale` et `seizieme_finale` ne sont pas proposées (voir Q3).

### 2.4 Section « Historique et palmarès » (modification seulement)

Description : « À la fin du tournoi : publiez l’édition dans la page « Historique » et validez son palmarès (menu
Compétition → Palmarès). » Repliée sauf si le tournoi est terminé.

| Champ | Libellé | Type | Défaut base | Règle | Rôle |
| --- | --- | --- | --- | --- | --- |
| `historique_publie` | « Publier cette édition dans l’historique du site » | interrupteur | `false` | désactivé tant que `statut ≠ termine` | Aide : « Possible seulement pour un tournoi terminé. Seules les distinctions validées apparaissent. » |
| `bilan` | « Bilan de l’édition (facultatif) » | zone de texte, max 1000 | — | — | Texte de la page Historique |

### 2.5 Section « Tirage au sort »

Description : « Étape phare du tournoi : tant qu’il n’a pas eu lieu, sa date est rappelée en haut des pages du
tournoi. »

| Champ | Libellé | Type | Bornes | Défaut | Rôle |
| --- | --- | --- | --- | --- | --- |
| `tirage_at` | « Date et heure du tirage » | date et heure (sans secondes) | — | — | Compte à rebours, rappel |
| `tirage_lieu` | « Lieu » | texte | max 150 | — | Affiché et envoyé |
| `tirage_infos` | « Message aux équipes (facultatif) » | texte | max 300 | — | Affiché et envoyé |
| `tirage_rappel_auto` | « Rappel automatique par e-mail la veille (J-1) aux présidents » | interrupteur | — | `true` | Commande `tirage:rappels` |

Aide de `tirage_rappel_auto` : si déjà envoyé, « Rappel déjà envoyé le {d/m/Y à HhMM}. Changer la date le renverra. » ;
sinon « Parti automatiquement 24 h avant le tirage. Vous pouvez aussi l’envoyer tout de suite avec le bouton « Envoyer
le rappel du tirage ». »

### 2.6 Section « Inscriptions »

| Champ | Libellé | Type | Bornes | Défaut | Rôle et aide |
| --- | --- | --- | --- | --- | --- |
| `montant_inscription` | « Frais d’inscription » | nombre, suffixe « F CFA » | min 0 + règle `PrixPaiement::regle()` | 0 | « Payés au moment de l’inscription en ligne. 0 = gratuit. » ; aide aux frais Mobile Money en dessous (`AideFrais::sous`) |
| `licences_gratuites` | « Licences offertes par équipe » | nombre | min 0 | 10 | « Données gratuitement à chaque équipe inscrite. » |
| `prix_licence` | « Prix d’une licence supplémentaire » | nombre, « F CFA » | 0 à 100 000 + `PrixPaiement::regle()` | 0 | « Au-delà des licences offertes, le président paie depuis l’onglet Licences du tournoi. 0 = pas de vente. » |
| `licences_supplementaires_max` | « Licences payantes au maximum par équipe » | nombre, facultatif | 0 à 500 | vide | « … Vide = pas de plafond. » |
| `score_forfait` | « Score d’un forfait » | nombre, suffixe « -0 » | 1 à 20 | 3 | obligatoire ; « L’équipe qui déclare forfait perd sur ce score. » |
| `max_joueurs_equipe` | « Joueurs au maximum par équipe » | nombre, facultatif | 1 à 500 | vide | « Plafond de joueurs dans l’effectif (offerts et payants confondus). Vide = pas de plafond. » |
| `reglement_pdf` | « Règlement du tournoi (PDF) » | fichier | PDF, 10 Mo, disque `public`, dossier `reglements` | — | « PDF de 10 Mo au plus. Les équipes le téléchargent depuis le formulaire d’inscription. Pour le changer : la croix retire l’actuel, puis déposez le nouveau. » |

`PrixPaiement::regle()` impose les règles de montant des paiements (lot 86 : minimum 200 F pour un paiement ; le
détail est hors de ce document, voir `docs/GUIDE_PAIEMENTS_FRAIS.md`).

### 2.7 Colonne de droite : « Statut », « Appartenance », « Images »

| Champ | Libellé | Type | Défaut | Règle | Rôle |
| --- | --- | --- | --- | --- | --- |
| `statut` | (statut) | liste `StatutTournoi` | `brouillon` | obligatoire | Aide : « Brouillon et Annulé : invisible sur le site. Inscriptions ouvertes ou En cours : mis en avant sur l’accueil. » |
| `est_mondialito` | « Appartient à Mondialito Sports » | interrupteur | `true` | — | Organisateur affiché |
| `organisateur` | « Propriétaire du tournoi » (exemple « Ex. : KOG ») | texte, max 120 | — | visible **et obligatoire** si `est_mondialito = false` | Affiché comme organisateur |
| `parrain` | « Parrain (facultatif) » | texte, max 120 | — | — | Affiché |
| `est_epingle` | « Compétition Mondialito épinglée » | interrupteur | `false` | — | « Toujours affichée sur la page Tournois et sur l’accueil (Mondialito, KO Mondialito, Veteran Ligue…). » |
| `ordre_epingle` | « Ordre d’affichage » | nombre, min 0 | 0 | si épinglé | Ordre des épinglés |
| `mis_en_avant` | « Tournoi actif du site » | interrupteur | `false` | — | « Prioritaire pour le bouton « Tournoi actif » quand plusieurs tournois sont en cours ou ouverts. » |
| `logo` | « Logo » | image carrée (`ChampImage::carre`, dossier `logos/tournois`) | — | — | |
| `photo_couverture` | « Image de couverture » | image paysage (`ChampImage::paysage`, dossier `tournois`) | — | — | |

### 2.8 Colonnes du tournoi absentes du formulaire

| Colonne | Écrite par | Rôle |
| --- | --- | --- |
| `slug` | `Tournoi::booted` (saving) | Adresse lisible, toujours unique : suffixe `-2`, `-3`… |
| `champion_id` | Moteur (finale), `PhaseFinaleService::genererTourSuivant`, `ArchiveTournoi::finaliser` | Équipe championne |
| `date_debut_initiale`, `date_fin_initiale`, `date_changee_at` | `Tournoi::booted` (saving) | Dates d'origine pour « Reporté / Avancé » |
| `tirage_rappel_envoye_at` | `RappelTirage::envoyer` ; remis à `null` quand `tirage_at` change | Rappel déjà parti |
| `tirage_tableau` (JSON) | `EliminationDirecteService::tirer` / `annuler` | Trace du tirage du tableau classique (§ 5.3) |
| `ordre_tirage` (JSON) | `Departage::ordreTirage` | Ordre du critère « tirage au sort », tiré une fois et conservé |
| `est_archive` | `ArchiveTournoi::creer` | Édition passée saisie après coup |
| `numero_edition` | Éditions passées, fiche tournoi | Numéro d'édition |
| `photo1`, `photo2` | aucune écriture trouvée dans le formulaire | Colonnes historiques de la migration de création (voir Q4) |

Champs liés au tournoi mais réglés ailleurs : `equipes.tete_de_serie` (fiche équipe, utilisé par l'élimination
classique) ; `equipes.statut` (validation des inscriptions).

---

## 3. Formats et modes de compétition

### 3.1 Poules puis phase finale

**Fichiers** : `app/Filament/Pages/Poules.php`, `app/Services/TiragePouleService.php`,
`app/Services/GenerateurMatchsService.php`, `app/Services/ClassementService.php`, `app/Services/QualificationService.php`,
`app/Filament/Pages/PhasesFinales.php`, `app/Services/SystemesCroisement.php`, `app/Services/TableauPersonnalise.php`,
`app/Services/CroisementService.php`, `app/Services/TypeCroisementService.php`, `app/Services/PhaseFinaleService.php`,
`app/Support/FormatTournoi.php`.

Déroulé dans l'administration (menu Compétition) :

1. **Poules et tirage** (`Poules`, sous-titre : « Créez les poules, faites le tirage au sort (ou placez les équipes à
   la main), puis générez tous les matchs de poule en une fois. »). Actions désactivées si aucun tournoi n'est choisi ou
   si le tournoi est en élimination directe.
   - « Créer les poules » : nombre proposé = ⌈max_equipe / max_equipe_poule⌉, saisie 1 à 16 ; poules nommées
     automatiquement « Poule A », « Poule B »… (lettres non encore utilisées). Crée au besoin la phase `groupes`
     (« Phase de groupes », ordre 1, `en_attente`).
   - « Tirage au sort » : toutes les équipes **approuvées** sont mélangées (`shuffle`) puis réparties en rotation dans
     les poules existantes (équipe i → poule i mod k). Les placements actuels sont remplacés.
   - « Ajouter une équipe » (par poule), « Retirer de la poule », « Supprimer la poule », « Vider les poules ».
   - « Générer les matchs » : chaque équipe rencontre une fois chaque équipe de sa poule (n(n-1)/2 matchs par poule),
     numérotés `M01`, `M02`…, statut `planifie` ; les matchs de poule déjà créés (non joués) sont remplacés.
   - « Calendrier des poules » : PDF, image, envoi aux présidents d'équipes approuvées (visible dès qu'un match de
     poule existe).
   - « Envoyer le rappel du tirage » (si `tirageAVenir()`).
   - À l'ouverture de la page et au changement de tournoi, les classements sont recalculés (édition passée :
     `ArchiveTournoi::finaliser`).
2. **Matchs** : programmés et joués dans « Matchs et résultats ». Chaque enregistrement d'un match de poule
   (création, statut, score, poule) ou sa suppression recalcule le classement de la poule (`Fixture::booted`).
3. **Classement de poule** (`ClassementService::recalculer`) : victoire 3 points, nul 1, défaite 0 ; double forfait :
   les deux perdent sauf vainqueur désigné (3 points). Matchs comptés : statut `encours` ou `termine` avec deux scores,
   et seulement si les deux équipes sont dans la poule. Ordre : points, puis critères de la phase `groupes` (§ 4.3),
   chaque place expliquée par rapport à la suivante (« Devant X : … » ou « À égalité parfaite avec X »).
4. **Phases finales** (`PhasesFinales`, sous-titre : « 1. Qualifiés 2. Croisements 3. Matchs de chaque tour
   4. Vainqueurs et tour suivant, jusqu’au champion. »).
   - « Déterminer les qualifiés » / « Actualiser les qualifiés » (§ 4.6). Égalité parfaite : fenêtre « Départager les
     équipes ».
   - « Générer les croisements » : fenêtre avec le système d'affrontement (pré-rempli avec `systeme_croisement`) ;
     système `libre` : répéteur « Duels » (« Équipe 1 », « Équipe 2 », différentes). Le système choisi est **enregistré
     dans le tournoi**. Le tour est créé **en brouillon** (`phases.regles.brouillon = true`, matchs `est_publie = false`).
   - Dans la boîte du brouillon : « Publier le tableau final » ou « Supprimer ce brouillon ».
   - « Tour suivant » : vainqueurs appariés 1-2, 3-4… (ou selon le tableau défini, § 3.7) ; après la finale, le
     champion est enregistré.
   - « Désigner le vainqueur » d'un duel (égalité ou correction), « Créer les matchs de ce tour », « Programmer les
     matchs ».
   - « Supprimer la phase finale » : tours éliminatoires, croisements et matchs supprimés ; poules conservées.
   - « Schéma des croisements » : la page publique « Comment se joue » en iframe (`?apercu=1`).

**Taille du tableau** (`FormatTournoi::placesPour`) : la plus petite valeur parmi 2, 4, 8, 16, 32 qui contient les
qualifiés directs (au-delà de 32 : 32). Places libres = taille − qualifiés directs.

**Nom du premier tour** (`FormatTournoi::premierTour`) : ≤ 2 « Finale », ≤ 4 « Demi-finales », ≤ 8 « Quarts de
finale », ≤ 16 « Huitièmes de finale », sinon « Seizièmes de finale ».

**Phase créée selon le nombre de qualifiés** (`CroisementService::trouverPhasePropice`) : 2 → finale, 4 → demi-finale,
8 → quart, 16 → huitième, 32 → seizième. Tout autre nombre est refusé (« Impossible d'avoir une phase éliminatoire avec
N équipe(s). »).

**Tours suivants** (`PhaseFinaleService::genererTourSuivant`) : 32 duels → seizièmes, 16 → huitièmes, 8 → quarts,
4 → demies, 2 → finale. Le nouveau tour est `en_attente` et ses matchs sont créés immédiatement.

### 3.2 Élimination directe classique (tableau fixe)

**Fichiers** : `app/Services/EliminationDirecteService.php`, `app/Filament/Pages/PhasesFinales.php`,
`resources/views/components/ms/regles-elimination.blade.php`, `resources/views/components/ms/schema-elimination.blade.php`.

- **Bornes** : 2 à 64 équipes approuvées (`MIN = 2`, `MAX = 64`).
- **Plan** (`plan(n)`) : taille = plus petite puissance de 2 ≥ n (12 → 16, 24 → 32, 48 → 64) ; exemptions = taille − n ;
  premier tour selon la taille (2 finale, 4 demi, 8 quart, 16 huitième, 32 seizième, 64 trente-deuxième) ;
  tours = log2(taille) ; matchs = n − 1.
- **Têtes de série** : celles fixées dans la fiche équipe (`tete_de_serie` 1, 2, 3…, puis par id), puis les autres
  équipes **tirées au sort** (Fisher-Yates avec `random_int`).
- **Placement** (`positions(taille)`) : placement classique 1-8-4-5-2-7-3-6 pour 8 places (récursif) : les têtes de
  série 1 et 2 ne se rencontrent qu'en finale, 1 et 4 qu'en demi-finale.
- **Exemptions** : une tête de série dont l'adversaire n'existe pas (au-delà du nombre d'équipes) est qualifiée
  d'office (`gagnant_id` posé, aucun match créé).
- **Tirage** (« Tirer le tableau ») : une seule phase créée (`statut en_cours`, `type_croisement tirage`), croisements,
  matchs du premier tour ; trace dans `tirage_tableau` (§ 5.3). Les tours suivants passent par « Tour suivant »
  (`PhaseFinaleService`).
- **Refaire** (« Refaire le tableau ») : possible tant qu'aucun match à élimination n'est `encours` ou `termine` ;
  motif obligatoire ; toutes les phases sauf `groupes` sont supprimées ; l'annulation est conservée dans
  `tirage_tableau.annulations` (date du tirage annulé, date d'annulation, auteur, motif) ; `champion_id` remis à null.
- La page Poules est inutilisable (actions désactivées). Le sous-titre devient « 1. Têtes de série 2. Tirer le tableau
  3. Matchs de chaque tour 4. Tour suivant, jusqu’au champion. »

### 3.3 Élimination tour par tour

**Fichier central** : `app/Services/Competition/Moteur.php` (docblock : « Moteur de l'élimination « tour par tour »
(scénario de référence : 24 équipes → 12 → 6 → 3 → finale) »).

Cycle d'un tour :

1. **Préparer** (`preparer`), bouton « Préparer le tirage du tour N » (ou « Refaire le brouillon » si un brouillon
   existe) :
   - réservé à un administrateur (sinon 403) ;
   - le tour précédent est d'abord **clôturé** (`cloturer`) ; si c'était la finale : erreur « La finale est jouée : le
     tournoi a son champion. » ;
   - transaction avec verrou sur le tournoi ;
   - équipes en lice (`enLice`) : tour 1 = équipes approuvées ; ensuite = décisions `qualifiee`, `exemptee`, `repechee`
     du dernier tour ;
   - moins de 2 équipes : « Il faut au moins 2 équipes approuvées. » (tour 1) ou « Il ne reste qu’une équipe. » ;
   - tirage côté serveur (`tirer`, § 5.4) ;
   - les brouillons précédents passent à `abandonne` ; un `Tirage` `brouillon` est créé ; journal « Tour N : tirage
     préparé (brouillon), n équipe(s). »
2. **Vérifier l'aperçu** (boîte du brouillon) ; « Supprimer le brouillon » le passe à `abandonne` (journal
   `brouillon_supprime`).
3. **Publier** (`publier`), bouton « Publier le tirage » :
   - refus si le tirage n'est plus un brouillon ou si un tirage est déjà publié pour ce tour ;
   - création de la phase : type et nom par `nomTour` (ci-dessous), `ordre = 100 + numéro`, `numero_tour`,
     `type_croisement tirage`, `statut en_cours`, `regles` = critères applicables + `regle_nul` + `regle_impair` (copie
     pour la traçabilité) ;
   - croisements des duels, puis des exemptions (équipe seule, `gagnant_id` posé) avec décision `exemptee` et sa
     raison ; repêchage : la décision du tour précédent devient `repechee` avec sa raison ;
   - `Tirage` → `publie` (auteur, date, phase) ; journal (« {nom} : tirage publié. {méthode}. A – B ; … Exemptée : … ») ;
   - création des matchs (`PhaseFinaleService::creerMatchs`) et e-mail à chaque président (`Notifications::programme`,
     contexte « Tirage publié : {nom} ») : son match ou son exemption avec la raison.
4. **Programmer et jouer** les matchs (§ 8.3). Un nul exige les tirs au but, sauf `regle_nul = criteres`.
5. **Clôturer** (automatique au « Préparer » suivant, ou par « Désigner le champion ») : décisions expliquées (§ 3.3.2).
6. Après la finale : « Désigner le champion » (`terminer`) clôture la petite finale éventuelle puis la finale.

#### 3.3.1 Nom et type d'un tour (`Moteur::nomTour`)

| Équipes entrant | Exemptée | Type | Nom |
| --- | --- | --- | --- |
| 2 | — | `finale` | « Finale » |
| 3 | 1 | `barrage` | « Barrage pour la finale » |
| 4 | — | `demi_finale` | « Demi-finales » |
| 8 | — | `quart_finale` | « Quarts de finale » |
| 16 | — | `huitieme_finale` | « Huitièmes de finale » |
| 32 | — | `seizieme_finale` | « Seizièmes de finale » |
| 64 | — | `trente_deuxieme_finale` | « Trente-deuxièmes de finale » |
| autre | — | `tour` | « Tour N (n équipes[, 1 exemptée]) » |

#### 3.3.2 Clôture d'un tour (`Moteur::cloturer`)

- **Déjà clôturé** (statut `termine` et décisions existantes) : les décisions ne sont **jamais recalculées en
  silence**. Si un vainqueur réel diffère du `gagnant_id` enregistré, le journal note `incoherence` (« {tour} : résultat
  modifié après la clôture (…). Décisions conservées. ») et une erreur demande de rouvrir le tour (texte au § 7.6).
- Sinon : tous les matchs doivent être `termine` (« N match(s) de « {tour} » ne sont pas terminés et validés. »).
- Vainqueurs posés (`determinerVainqueurs` : au score, sinon aux tirs au but).
- Nul sans vainqueur et `regle_nul = criteres` : départage par `classerCumul` sur tous les matchs du tournoi ;
  explication « Match nul : départagée selon le règlement (…) ».
- Nul sans vainqueur sinon : erreur « Match nul sans vainqueur : saisissez les tirs au but de A – B. »
- Décisions par duel : vainqueur `qualifiee` (`champion` en finale, `troisieme` au match pour la 3e place) avec
  « Vainqueur 2-1 (tirs au but 4-3) contre X » ; perdant `eliminee` (`quatrieme` au match pour la 3e place) avec
  « Battue 1-2 (tirs au but 3-4) par X », sauf s'il est déjà `repechee`. Finale : `champion_id` du tournoi posé.
- Format par étapes : qualification directe si l'étape la prévoit (§ 3.4.4).
- Phase → `termine` ; journal « {tour} clôturé : décisions de qualification enregistrées. »

#### 3.3.3 Refaire un tirage publié (`Moteur::refaire`), bouton « Refaire le tirage publié »

- Seul un tirage `publie` ; motif d'au moins 5 caractères (champ « Motif (public) », 5 à 250) ;
- refus si un match du tour est `encours` ou `termine`, ou si le tour suivant existe ;
- repêchages annulés (décision remise à `eliminee` : « Éliminée (repêchage annulé avec le tirage) ») ;
- phase supprimée (matchs, duels et décisions suivent) ; tirage → `remplace` avec le motif ; journal `tirage_refait` ;
- nouveau brouillon préparé immédiatement (`remplace_id` = ancien tirage).

#### 3.3.4 Rouvrir le dernier tour (`Moteur::rouvrir`), bouton « Rouvrir le dernier tour »

- Visible si le dernier tour est `termine` ; motif ≥ 5 caractères ;
- refus si un tour de numéro supérieur existe ;
- brouillons → `abandonne` ; décisions du tour supprimées ; `gagnant_id` effacés ; `regles.selection` retiré ; phase →
  `en_cours` ; finale : `champion_id` effacé ; journal `tour_rouvert`.

#### 3.3.5 Plan prévu (`Moteur::planPrevu`)

Calculé à partir des seules règles (aucun match nécessaire), limité à 12 tours. Exemple 24 équipes, impair →
exemption tirée au sort : 24 (12 matchs) → 12 (6) → 6 (3) → 3 (1 exemptée + 1 barrage) → 2 (finale) : 23 matchs.
Notes affichées :
- « Nombre impair : le meilleur perdant du tour précédent est repêché selon les critères. » (repêchage, tour > 1) ;
- « Nombre impair : l’équipe la mieux classée selon les critères est exemptée. » (exemption par critères, tour > 1) ;
- « Nombre impair : une équipe est exemptée par tirage au sort. » (sinon).

#### 3.3.6 Classement final (`Moteur::classementFinal`)

Championne d'abord, puis les éliminées groupées par tour (le plus tardif d'abord) ; dans un même tour, classement par
`classerCumul` (critères généraux, tous les matchs). Le match pour la 3e place départage les deux perdants des
demi-finales (« vainqueur du match pour la 3e place ») ; libellés « Championne », « Éliminée : {tour} », « 3e place »,
« 4e place ». Affiché dans Phases finales quand le champion est connu.

### 3.4 Format Challenge (en détail)

**Fichiers** : `app/Services/Competition/Etapes.php`, `app/Services/Competition/Moteur.php`
(`preparerEtape`, `protegeesEnAttente`, `qualifierDirectement`), formulaire (`etapes`, `petite_finale`),
`tests/Feature/FormatChallengeTest.php`.

Le Challenge **n'est pas un moteur distinct** : c'est un **modèle** (`Etapes::challenge24()`) de la mécanique « par
étapes », chargé à la sélection de `challenge` si `etapes` est vide, ou par l'action « Charger le modèle Challenge
(24 équipes) ». Il reste modifiable.

#### 3.4.1 Le modèle `challenge24()`

| # | `nom` | `type` | `entrantes` | `appariement` | Autres réglages |
| --- | --- | --- | --- | --- | --- |
| 1 | Premier tour | `tour` | `inscrites` | `tirage` | `qualification_directe = true`, `nombre_directes = 4`, `criteres_directes = [buts_marques, difference_buts, buts_encaisses, fair_play]`, `dernier_recours = tirage_au_sort`, `performances = etape` |
| 2 | Barrages | `barrage` | `vainqueurs` | `tirage` | — |
| 3 | Quarts de finale | `quart_finale` | `vainqueurs`, `protegees` | `tirage_protege` | — |
| 4 | Demi-finales | `demi_finale` | `vainqueurs` | `tableau` | `paires = "1-4, 2-3"` |
| 5 | Finale | `finale` | `vainqueurs` | `tableau` | `paires = "1-2"` |

Effectifs pour 24 équipes (`Etapes::valider`) :

| Étape | Équipes | Matchs | Sortie |
| --- | --- | --- | --- |
| Premier tour | 24 | 12 | 12 vainqueurs, dont 4 qualifiés directement (protégés) → 8 « vainqueurs » |
| Barrages | 8 | 4 | 4 vainqueurs |
| Quarts | 4 vainqueurs + 4 protégées = 8 | 4 | chaque protégée contre un vainqueur de barrage |
| Demi-finales | 4 | 2 | VQ1–VQ4, VQ2–VQ3 |
| Finale | 2 | 1 | champion ; option : match pour la 3e place |

Total : 23 matchs (24 avec la 3e place).

#### 3.4.2 Les équipes entrantes, étape par étape

Calcul réel (`Moteur::preparerEtape`) :
- `inscrites` : équipes **approuvées** ;
- `vainqueurs` : décisions `qualifiee`, `exemptee`, `repechee` de l'étape précédente (les `protegee` n'en font **pas**
  partie : elles ne jouent pas l'étape suivante) ;
- `perdants` : décisions `eliminee` de l'étape précédente ;
- `protegees` : équipes `protegee` (de n'importe quelle étape antérieure) qui n'ont encore joué **aucun croisement d'un
  tour postérieur** à leur protection (`protegeesEnAttente`) ;
- doublons retirés ; il faut un nombre **pair** et au moins 2 (sinon message § 7.6).

#### 3.4.3 Les trois appariements

- `tirage` : mélange Fisher-Yates (`random_int`), puis paires 2 à 2. Méthode « Tirage au sort intégral des
  confrontations ».
- `tirage_protege` (si des protégées entrent) : protégées et autres mélangées séparément ; chaque protégée reçoit un
  adversaire non protégé ; les non protégées restantes s'affrontent ; **l'ordre des matchs (Q1, Q2…) est lui aussi tiré
  au sort**. Méthode « Tirage au sort avec protection : les N équipes qualifiées directement ne peuvent pas se
  rencontrer ». Plus de protégées que d'adversaires : refus. S'il n'y a aucune protégée, l'étape se comporte comme un
  tirage intégral.
- `tableau` : aucune nouvelle tirage ; pour chaque paire « x-y », vainqueur du match x contre vainqueur du match y de
  l'étape précédente (`position_croisement`). Origine affichée « Vainqueur Mx contre vainqueur My ». Méthode « Tableau
  fixe ({paires}) : pas de nouveau tirage ». Vainqueur inconnu : refus.

#### 3.4.4 Qualification directe (fin du premier tour du Challenge)

`Moteur::qualifierDirectement`, appelée à la clôture si l'étape a `qualification_directe` et `nombre_directes > 0` :

1. candidates = les vainqueurs (`qualifiee`) de l'étape ;
2. matchs pris en compte : ceux de l'étape (`performances = etape`) ou tous les matchs terminés du tournoi (`cumul`) ;
3. critères = `criteres_directes` (ou `Criteres::DEFAUT` si vide) + `tirage_au_sort` en dernier si
   `dernier_recours = tirage_au_sort` ;
4. classement `Departage` ; N = min(`nombre_directes`, nombre de vainqueurs − 1) ;
5. les N premières deviennent `protegee` (« Qualifiée directement : 2e sur 12 vainqueurs (…chiffres…). ») ; les autres
   restent `qualifiee` (« Qualifiée, 5e sur 12 : passe par l’étape suivante (…). ») ; à la frontière, la raison
   (« Devant X : … » / « Derrière X : … ») ;
6. tableau complet (rang, statistiques, directe ou non) enregistré dans `phases.regles.selection` (nombre, critères,
   performances, classement) pour le public ;
7. journal `qualification_directe`.

Chiffres de l'explication : « {b} but(s) marqué(s), différence {±d}, {e} encaissé(s), fair-play {f} ».

#### 3.4.5 Comment le moteur suit le Challenge tour par tour

- Le numéro du tour = le rang de l'étape (`numero_tour` 1 = étape 1). `Moteur::etape($t, n)` lit `etapes[n-1]`.
- Au tour 1, la configuration est revalidée **contre le nombre réel d'équipes approuvées** ; incohérence : « Configuration
  incohérente avec les équipes approuvées : … ».
- Plus d'étape : « Toutes les étapes prévues ont été jouées. »
- À la publication, le **nom** et le **type** de la phase sont ceux de l'étape (type `auto` → `nomTour`).
- Pas d'exemption ni de repêchage dans le format par étapes (`exemptes` et `repeches` vides) : `regle_impair` ne s'y
  applique pas ; les nombres impairs sont refusés par la validation.
- Petite finale : publiée **en même temps que la finale**, si `petite_finale` est vrai et que le tour précédent compte
  exactement deux `eliminee` ; phase `troisieme_place` « Match pour la 3e place » (sans `numero_tour`), mêmes règles que
  la finale ; matchs créés et présidents prévenus (contexte « Match pour la 3e place »).
- Le plan affiché (`Moteur::plan`) ajoute pour chaque étape les notes : « N équipe(s) qualifiée(s) directement entrent
  ici, protégées : elles ne se rencontrent pas. », « À la fin de l’étape, les N meilleurs vainqueurs (…) sont qualifiés
  directement. », « Pas de nouveau tirage : les affiches sont fixées à l’avance. »

#### 3.4.6 Autres nombres d'équipes

Le modèle est conçu pour 24. La validation refuse de l'appliquer tel quel à 16, 32 ou 48 équipes : il faut adapter le
nombre de qualifiées directes et les étapes (`GUIDE_FORMATS_TOURNOIS.md` § 6 ; lot 72).

### 3.5 Format personnalisé (élimination par étapes)

Même mécanique que le Challenge (§ 3.4), avec des étapes saisies librement (max 10). Toutes les combinaisons sont
permises tant que `Etapes::valider` les accepte (§ 7.3). `tests/Feature/FormatChallengeTest.php` couvre un format
personnalisé de 12 équipes.

### 3.6 Validation mathématique des étapes (`Etapes::valider`)

Simulation des effectifs, sans rien créer, pour N = `max_equipe` (formulaire) ou le nombre d'équipes approuvées
(préparation du tour 1). Pour chaque étape i :

- entrées = N (étape 1) ; sinon somme des vainqueurs (matchs − directes de l'étape précédente), protégées en attente et
  perdants (= matchs de l'étape précédente) selon `entrantes` ;
- matchs = entrées ÷ 2 ;
- protégées en attente = protégées − protégées entrantes + directes ;
- en fin de parcours : la dernière étape doit avoir 1 match et aucune protégée en attente.

Les messages sont au § 7.3. L'enregistrement du formulaire est refusé tant que la configuration est incohérente.

### 3.7 La fonctionnalité ajoutée après le Challenge : le tableau final défini par l'organisation

D'après l'historique (`git log` : lot 72 « Format Challenge et format personnalisé », puis lot 74 « tableau final
défini (QF1 1er A–2e B… DF1 QF1–QF3), dessin des croisements dans le back-office, brouillon supprimable avant
publication, saisie des tournois passés sans alerte »), la fonctionnalité ajoutée juste après le Challenge est le
**tableau final défini par l'organisation** (`systeme_croisement = personnalise`), accompagné des **brouillons avant
publication**. Le format personnalisé par étapes, lui, est livré **en même temps** que le Challenge (lot 72).
**Question ouverte Q5** : confirmer que c'est bien de cette fonctionnalité qu'il s'agit.

**Fichier** : `app/Services/TableauPersonnalise.php` ; usage dans `PhasesFinales`, `PhaseFinaleService`,
`SchemaTournoi::toursPersonnalises`, `tests/Feature/Lot74TableauDefiniTest.php`.

- Stockage : `tournois.tableau_final = {premier: "1A-2B, …", suivants: ["1-3, 2-4", "1-2"]}` (le formulaire enregistre
  les suivants sous la forme `[{paires: "…"}]` ; `config()` accepte les deux formes).
- **Codes de places** : `{rang}{lettre}` (« 1A » = 1er de la poule A, « 2B ») ou `R{n}` (repêché n, du mieux au moins
  bien classé). Lecture par expression régulière, séparateur « - » ou « – », majuscules forcées.
- **Tours suivants** : « 1-3, 2-4 » ou « QF1-QF3, QF2-QF4 » (les lettres sont ignorées).
- **Libellés des matchs** (`prefixe`) : 1 match « Finale », 2 « DF », ≤ 4 « QF », ≤ 8 « HF », ≤ 16 « SF », au-delà
  « M » ; d'où QF1, DF2… ; `libellePlace` : « 1er A », « 2e B », « Repêché 2 ».
- **Correspondance réelle** (`duelsReels`) : un code `{rang}{lettre}` désigne le qualifié de ce rang dans la poule de
  rang alphabétique `lettre` (poules triées par nom) ; les repêchés sont les qualifiés non désignés, triés par
  statistiques moyennes (points, différence, buts) puis rang.
- **Codes possibles** (`codesPossibles`) : pour chaque poule (ou les poules prévues), rangs 1 à
  `nbr_equipe_qualifie_poule + 1`, plus R1 à R4.
- **Tours suivants réels** : `PhaseFinaleService::genererTourSuivant` applique `pairesTour(t, index)` si le nombre de
  paires correspond ; sinon il revient aux duels voisins (1-2, 3-4).
- **Génération** : si la configuration a des erreurs, aucun duel, ou une place sans équipe : notification « Tableau
  défini incomplet » (textes § 7.5).
- **Schéma** : « QF1 1er A – 2e B », puis « Vainqueur QF1 » contre « Vainqueur QF3 » ; les noms des qualifiés
  remplacent les codes dès qu'ils sont connus (`PhasesFinales::nomsParPlace`).

---

## 4. Règles de compétition

### 4.1 Critères de départage (`app/Services/Competition/Criteres.php`)

| Clé | Libellé | Explication | Sens |
| --- | --- | --- | --- |
| `difference_buts` | Différence de buts | Buts marqués moins buts encaissés. | plus = mieux |
| `buts_marques` | Meilleure attaque | Le plus de buts marqués. | plus = mieux |
| `buts_encaisses` | Meilleure défense | Le moins de buts encaissés. | moins = mieux |
| `fair_play` | Fair-play | Le moins de points de pénalité selon le barème des cartons. | moins = mieux |
| `cartons_jaunes` | Moins de cartons jaunes | Le moins de cartons jaunes. | moins = mieux |
| `victoires` | Plus de victoires | Le plus de matchs gagnés. | plus = mieux |
| `confrontation_directe` | Confrontation directe | Les résultats des matchs entre les équipes à égalité. | plus = mieux |
| `tirage_au_sort` | Tirage au sort | Ordre tiré au sort par le serveur, une seule fois, et conservé. | n° 1 = mieux |

- **Défaut** (`Criteres::DEFAUT`) : différence de buts, meilleure attaque, moins de cartons jaunes (l'ordre historique
  des poules).
- `Criteres::nettoyer` : garde les clés connues, sans doublon, dans l'ordre donné.
- Ajouter un critère = l'ajouter dans `Criteres::LISTE` et dans `Departage::valeurs` / `texte`.

### 4.2 Ordre d'application (`app/Services/Competition/Departage.php`)

- Tri récursif : on groupe par valeur du 1er critère ; dans chaque groupe à égalité, on applique le suivant, etc.
- En poule (`parPoints = true`), **les points passent toujours d'abord**.
- `confrontation_directe` : mini-classement des seuls matchs entre les équipes **encore à égalité** ; valeur = points ×
  1000 + différence de buts.
- `tirage_au_sort` : ordre `Tournoi.ordre_tirage` (§ 5.6).
- Chaque séparation produit une raison : « plus de points (7 contre 5) », « meilleure différence de buts (+3 contre
  +1) », « meilleure attaque (7 buts marqués contre 5) », « meilleure défense (2 buts encaissés contre 4) », « meilleur
  fair-play (1 point de pénalité contre 4) », « moins de cartons jaunes (1 contre 3) », « plus de victoires (2 contre
  1) », « confrontation directe », « tirage au sort (n° 1 contre n° 3) ».
- Égalités parfaites restantes : retournées dans `egalites` (l'ordre d'entrée est alors conservé, voir Q6).

**Statistiques** (`app/Services/Competition/Statistiques.php`) :
- calculées sur des matchs terminés ; **les tirs au but ne comptent jamais comme des buts** ;
- un match qui exige un vainqueur (tableau, barrage) compte victoire/défaite d'après `vainqueurId()` (tirs au but
  compris) ; sinon nul = 1 point ;
- cartons annulés exclus (portée globale du modèle `Carton`) ; cartons `jaune` → `cartons_jaunes`, tout autre type
  (`rouge`, `jaune_rouge`) → `cartons_rouges` ; `fair_play` = somme du barème par type.

### 4.3 Règles par phase (`app/Services/Competition/Regles.php`)

- Règle générale : `tournois.criteres` nettoyé, ou `Criteres::DEFAUT` s'il est vide.
- Barème : `Criteres::BAREME_DEFAUT` (jaune 1, jaune_rouge 3, rouge 3) complété par `bareme_fair_play` (valeurs
  numériques seulement).
- **Clés d'une phase** (`Regles::cles`), de la plus précise à la plus générale : `groupes` (phase de groupes), puis le
  type de la phase s'il n'est ni `groupes` ni `tour` (`quart_finale`, `barrage`…), puis `tour_{numéro}`. La **première
  règle trouvée** l'emporte.
- **Application** (`Regles::pour`) :
  - pas de règle, mode `herite` ou aucun critère propre → règles générales, source « Règles générales du tournoi » ;
  - `propres` → critères de la phase seuls, source « Règles propres à cette phase » ;
  - `combinees` → critères de la phase puis généraux (sans doublon), source « Règles de la phase, puis règles
    générales ».
- Où servent ces critères :
  - classement des poules (clé `groupes`) ;
  - exemption par critères, repêchage, nul tranché par critères (`classerCumul` avec les clés de la phase précédente) ;
  - classement final (clés `null` → règles générales).
- **Hors des poules, les critères portent sur tous les matchs joués depuis le début du tournoi** (`classerCumul`).

### 4.4 Nombres impairs (tour par tour) (`Regles::IMPAIRS`, `Moteur::tirer`)

| Valeur | Libellé | Effet |
| --- | --- | --- |
| `exemption_tirage` | « Une équipe exemptée par tirage au sort » | Exemptée tirée au sort (`random_int`) ; raison « Exemption tirée au sort par le serveur (nombre impair d’équipes : N) » |
| `exemption_criteres` | « L’équipe la mieux classée selon les critères est exemptée » | 1re de `classerCumul` ; raison « Équipe la mieux classée selon les critères (…) : Devant… » ; méthode « Exemption de la mieux classée, puis tirage au sort des confrontations » |
| `repechage` | « Le meilleur perdant est repêché selon les critères » | Meilleur `eliminee` du tour précédent ajouté ; raison « Meilleur perdant du tour précédent selon les critères (…) » ; méthode « Repêchage du meilleur perdant, puis tirage au sort des confrontations » |

- **Au tour 1** (aucun résultat), les règles par critères et le repêchage sont impossibles : exemption tirée au sort,
  avec la mention « . Règle prévue impossible à ce stade : tirage au sort ».
- Si le repêchage laisse encore un nombre impair (aucun perdant), une exemption suit.
- « Jamais d'équipe inventée ni de match impossible. »

### 4.5 Matchs nuls : tirs au but, prolongations, critères (`Regles::NULS`)

| Valeur | Libellé | Effet dans le code |
| --- | --- | --- |
| `tirs_au_but` (défaut) | « Tirs au but » | Un match qui exige un vainqueur ne peut pas finir nul sans tirs au but ; la clôture le refuse |
| `prolongations_tab` | « Prolongations puis tirs au but » | **Même traitement que `tirs_au_but`** : seul le texte publié change (voir Q7) |
| `criteres` | « Critères de départage du tournoi (si le règlement le prévoit) » | `Fixture::exigeVainqueur()` devient faux (hors barrage) : le match peut finir nul ; le moteur tranche à la clôture par les critères |

- **Qui exige un vainqueur** (`Fixture::exigeVainqueur`) : un match de barrage (`est_barrage`), ou tout match d'une
  phase autre que `groupes` ; sauf `regle_nul = criteres` (hors barrage).
- **Vainqueur d'un match** (`Fixture::vainqueurId`) : terminé avec scores ; au score ; nul + double forfait → vainqueur
  désigné ; nul + vainqueur exigé + tirs au but → aux tirs au but ; sinon aucun.
- Feuille de match : « Terminer le match » sur un nul demande les tirs au but quand un vainqueur est exigé (lot 36).
- Poules : un nul ne demande rien.
- Phase finale hors moteur (poules, tableau classique) : nul sans tirs au but → l'organisation départage avec
  « Désigner le vainqueur ».

### 4.6 Places libres après les poules et repêchage (`ChoixDerniereEquipe`, `QualificationService`)

Principe (`QualificationService`) :
1. qualifiés directs : les `nbr_equipe_qualifie_poule` premiers de chaque poule ;
2. tableau complété à 2, 4, 8, 16 ou 32 ; les places libres vont aux **suivants** : rang N+1 de chaque poule, puis
   N+2… tant qu'il en faut ;
3. si les poules n'ont pas la même taille ou le même nombre de matchs joués, comparaison **en moyenne par match** ;
4. égalité parfaite à la limite : l'administration choisit (`admin_choix`).

| Valeur | Libellé | Tri (plus grand = mieux) | Explication publiée |
| --- | --- | --- | --- |
| `best4e` | Meilleurs suivants (points, puis différence de buts) | points, différence, buts marqués, −discipline | « On compare les équipes classées juste après les qualifiés de chaque poule : le plus de points, puis la meilleure différence de buts, puis le plus de buts marqués, puis le moins de cartons. Les meilleures prennent les places libres. » |
| `tirage` | Tirage au sort | tirage reproductible (§ 5.5) | « Les équipes classées juste après les qualifiés de chaque poule sont tirées au sort pour les places libres. Le tirage est fait une seule fois par l’organisation. » |
| `attaque` | Meilleure attaque | buts marqués, différence, points | « Parmi les équipes classées juste après les qualifiés, celles qui ont marqué le plus de buts prennent les places libres. Égalité : différence de buts, puis points. Récompense le jeu offensif. » |
| `fair_play` | Fair-play (le moins de cartons) | −discipline, points, différence | « … le moins de points de discipline … (carton jaune = 1 point, carton rouge = 3 points). Égalité : points, puis différence de buts. Récompense le jeu propre. » |
| `defense` | Meilleure défense (le moins de buts encaissés) | −buts encaissés, points, différence | « … encaissé le moins de buts … Égalité : points, puis différence de buts. Calculé automatiquement, sans match supplémentaire. » |
| `victoires` | Le plus de victoires | victoires, différence, buts marqués | « … gagné le plus de matchs … Égalité : différence de buts, puis buts marqués. Calculé automatiquement, sans match supplémentaire. » |
| `barrage` | Match de barrage | voir ci-dessous | « Les meilleures équipes classées juste après les qualifiés jouent un match de barrage (la meilleure contre la moins bonne). Le vainqueur est qualifié. Match nul : tirs au but, et l’organisation enregistre le vainqueur. » |

`discipline` = jaunes + 3 × rouges, **barème fixe** (voir Q8).

**Barrage** :
1. pas encore de barrage : les 2 × (places libres) meilleurs suivants (tri `best4e`) s'affrontent, meilleur contre
   moins bon ; deux équipes de la même poule sont séparées par échange avec un autre barrage ; matchs créés dans la phase
   de groupes avec `est_barrage = true` ; message « N match(s) de barrage créé(s) : programmez-les dans « Matchs et
   résultats », puis actualisez les qualifiés une fois joué(s). » ;
2. barrages tous terminés : les vainqueurs sont qualifiés (type `barrage`) ; nul avec tirs au but → vainqueur aux tirs
   au but ; nul sans tirs au but → l'administration désigne le vainqueur (`admin_choix`).

Types enregistrés dans `qualifications.type` : `direct`, la valeur du système (`best4e`, `attaque`…), `admin_choix`,
`barrage`.

**Repêchage**, trois sens dans le code :
- après les poules : les qualifiés au titre des places libres (« Repêché 1 », codes `R1`…) ;
- tour par tour : `regle_impair = repechage` (§ 4.4) ;
- format par étapes : `perdants` peut être choisi comme entrantes d'une étape (pas de repêchage automatique).

### 4.7 Systèmes de croisement après les poules (`SystemeCroisement`, `SystemesCroisement`)

Les systèmes travaillent sur des « places » (`places()`) : id, poule, ordre alphabétique de la poule, rang, clé
[points, différence, buts] **en moyenne par match**. Les duels sont rendus dans l'ordre du tableau (vainqueurs 1 et 2
se rencontrent ensuite, puis 3 et 4…).

| Valeur | Libellé | Règle (code) | Explication publiée (extrait fidèle) |
| --- | --- | --- | --- |
| `rotation` (défaut) | Poule suivante (1er A contre 2e B, 1er B contre 2e C…) | 1er poule i contre 2e poule i+1 (la dernière avec A) ; restants : meilleurs contre moins bons | « Le 1er de chaque poule affronte le 2e de la poule suivante … et le 1er de la dernière poule contre le 2e A. Les autres qualifiés (repêchés) affrontent les équipes restantes, les mieux classées contre les moins bien classées. » |
| `jumelees` | Poules jumelées (A avec B, C avec D…) | A/B, C/D… ; le duel « retour » (1er B – 2e A) va dans l'autre moitié du tableau | « … les deux équipes d’une même poule ne peuvent se retrouver qu’en finale. Comme à la Coupe du monde. » |
| `miroir` | Poules en miroir (A avec la dernière poule…) | poule i avec poule k−1−i, retours dans l'autre moitié | « … Les équipes qui ne se sont jamais croisées se rencontrent. » |
| `classement` | Classement général (meilleur contre moins bon) | tri général, 1 contre n, 2 contre n−1 | « Tous les qualifiés sont classés ensemble (points, puis différence de buts, puis buts marqués, en moyenne par match)… » |
| `protege` | Tableau protégé (les meilleurs séparés jusqu’au bout) | tri « têtes » (rang puis stats), placement `ordreProtege` | « … les deux meilleurs ne puissent se rencontrer qu’en finale, les quatre meilleurs qu’en demi-finales. » |
| `tetes_serie` | Tirage avec têtes de série | moitié supérieure = têtes ; adversaire tiré parmi les autres, pas de la même poule ; placement protégé | « Les 1ers de poule sont têtes de série : chacun reçoit par tirage au sort un adversaire parmi les autres qualifiés, jamais de sa propre poule… » |
| `tirage` | Tirage au sort intégral | mélange complet | « Toutes les affiches sont tirées au sort, seule règle : deux équipes de la même poule ne se rencontrent pas au premier tour. » |
| `personnalise` | Tableau défini par l’organisation (1er A contre 2e B…, puis QF1 contre QF3…) | `TableauPersonnalise` (§ 3.7) | « L’organisation fixe à l’avance tout le tableau… » |
| `libre` | Libre : l’organisation compose les duels | duels saisis à la main | « … par exemple après un tirage public lors de la réunion des présidents. » |

- **Jamais deux équipes de la même poule au premier tour** (sauf `libre` et `personnalise`) : `separerPoules` échange
  l'adversaire avec le duel le plus proche possible.
- `aleatoire()` = `tetes_serie`, `tirage`, `libre` : le schéma public affiche « Adversaire tiré au sort » au lieu des
  affiches.
- Correspondance avec l'ancien enum `TypeCroisementEliminatoire` (`phases.type_croisement`) : `personnalise` → `libre`,
  `tirage` → `tirage`, `classement` → `classement`, `rotation` → `poules`, autres → `libre`. Les duels calculés sont
  enregistrés tels quels (`pairesImposees`).

### 4.8 Tableau défini par l'organisation

Voir § 3.7 (format, codes, modèles, vérification, messages).

### 4.9 Petite finale (match pour la 3e place)

- **Formats par étapes** : réglage `petite_finale` ; validation « Le match pour la 3e place demande des demi-finales
  avant la finale. » (au moins 2 étapes) ; publiée avec la finale (§ 3.4.5) ; décisions `troisieme` / `quatrieme` ;
  classement final et palmarès (`troisieme`).
- **Tour par tour** : le réglage n'est pas affiché ; la publication de la finale crée pourtant la petite finale si
  `petite_finale` est vrai en base (voir Q9).
- **Poules / tableau classique** : aucune création automatique trouvée dans `PhaseFinaleService` (le type
  `troisieme_place` est exclu de `dernierePhase`). Les éditions passées peuvent saisir un match pour la 3e place à part
  (lot 77).

### 4.10 Schéma expliqué au public

- **Page** `/tournois/{slug}/comment-se-joue` (`App\Livewire\Tournoi\Schema`, vue `livewire/tournoi/schema.blade.php`),
  imprimable ; données `App\Support\SchemaTournoi` ; composants `x-ms.schema-tournoi` (poules),
  `x-ms.schema-elimination` (élimination), `x-ms.regles-elimination`.
- **Avant le premier match** : schéma calculé à partir des seules règles (poules prévues, qualifiés, places libres,
  tableau numéroté M1…Mn ou tableau défini, tours jusqu'au champion, règle des nuls, des impairs, critères dans
  l'ordre, questions fréquentes).
- **En direct** (`SchemaTournoi::pour($t, $noms, $enDirect)`) : vraies poules (équipes, points, qualifiées) dès qu'elles
  existent ; parcours et tableau d'après les vraies phases (`tableauReel`, `poulesReelles`, `champion`) ; les phases en
  brouillon sont exclues.
- **Règles standard** de l'élimination (`EliminationDirecteService::regles`) si `regles_elimination` est vide :
  - par étapes : une ligne par étape (nom, appariement, paires, qualification directe), petite finale, nul ;
  - tour par tour : tirage à chaque tour, nul, impair, départage ;
  - classique : tableau de N places, exemptions des têtes de série, tirage publié, 1 et 2 seulement en finale,
    départage.
- **Phase finale publique** (`App\Livewire\Tournoi\PhaseFinale`) : tableau, décisions par tour avec explications,
  historique des tirages (y compris refaits, avec motif), statistiques de la qualification directe, décisions 3e/4e.
- **Espace président** : « L’essentiel du règlement » (`SchemaTournoi::essentiel`, 4 ou 5 points).
- **Administration** : le même schéma en iframe (`?apercu=1`, administrateurs seulement), clé par tournoi.

---

## 5. Tirages au sort

### 5.1 Le rendez-vous du tirage (communication)

- Champs `tirage_at`, `tirage_lieu`, `tirage_infos`, `tirage_rappel_auto` (§ 2.5).
- `tirageFait()` : élimination → `tirage_tableau.duels` rempli ; poules → au moins une équipe placée dans une poule.
- `tirageAVenir()` : `tirage_at` défini, pas plus de 3 h écoulées, tirage pas fait.
- Affichage (`x-ms.rappel-tirage`) : grande boîte sur l'accueil du tournoi, bande jaune sur les autres pages, compte à
  rebours (`compteTirage()` : « Aujourd’hui », « Demain », « Dans N jours ») ; **visible seulement** par les
  administrateurs et les présidents des équipes `approuve` ou `en_attente` (`tirageConcerne()`, lot 60).
- Rappel e-mail (`App\Services\RappelTirage`, mail `App\Mail\RappelTirage`) : aux présidents des équipes `approuve` ou
  `en_attente`, ayant un e-mail. Automatique (`envoyerLesRappelsDuJour`, commande `tirage:rappels` toutes les heures)
  pour les tournois avec rappel automatique, non envoyé, tirage dans les 24 h et pas encore fait ; ou manuel (bouton
  « Envoyer le rappel du tirage » sur le tournoi et sur Poules et tirage). Changer `tirage_at` remet
  `tirage_rappel_envoye_at` à null.

### 5.2 Tirage des poules

`TiragePouleService::tirerAleatoire` : `shuffle()` des équipes approuvées, répartition en rotation. Bloqué si un match de
poule est `encours` ou `termine`. Générateur : celui de `Collection::shuffle` (non tracé, aucune trace conservée ; voir
Q10).

### 5.3 Tirage du tableau (élimination classique)

`EliminationDirecteService::tirer` : têtes fixées puis Fisher-Yates `random_int`. Trace dans `tirage_tableau` :
`fait_le`, `par` (nom de l'administrateur), `methode` (« Tirage au sort intégral » ou « N tête(s) de série fixée(s),
puis tirage au sort des autres équipes »), `taille`, `exemptions`, `ordre` (tête, équipe, nom, fixée), `duels`
(position, têtes, équipes ou « Exempt »), `annulations`. Double tirage simultané empêché par verrou et nouvelle
vérification (« Le tableau vient d’être tiré. »).

### 5.4 Tirage de chaque tour (tour par tour, étapes)

Côté serveur, `random_int` + Fisher-Yates ; brouillon → publication ; aucune modification silencieuse après publication
(§ 3.3). Le `Tirage.resultat` conserve : `equipes`, `duels` (a, b, noms, origine éventuelle), `exemptes` et `repeches`
(id, nom, raison), `methode`, et pour les étapes `etape` (copie normalisée + numéro) et `protegees`.

### 5.5 Tirage des places libres (après les poules)

`ChoixDerniereEquipe::Tirage` : candidats triés par id, graine `crc32(id_tournoi:ids)` (`mt_srand`), mélange,
réinitialisation de la graine. **Même résultat à chaque calcul** tant que les candidats ne changent pas.

### 5.6 Critère « tirage au sort »

`Departage::ordreTirage` : chaque équipe sans numéro en reçoit un, à la suite, dans un ordre aléatoire (`random_int`),
enregistré dans `tournois.ordre_tirage` (`saveQuietly`). Recalculer un classement ne change jamais un tirage fait.

### 5.7 Tirage des croisements après les poules

`SystemesCroisement::paires` avec `mt_rand`, graine facultative : sans graine dans l'administration (résultat réel non
reproductible), graine `1` dans le schéma public (exemple stable). Le résultat réel est figé une fois les croisements
enregistrés (brouillon puis publication).

---

## 6. Cycle de vie du tournoi

### 6.1 Statuts (`App\Enums\StatutTournoi`)

| Valeur | Libellé | Visible sur le site (`estPublic`) |
| --- | --- | --- |
| `brouillon` | Brouillon | non |
| `ouvert` | Inscriptions ouvertes | oui |
| `en_cours` | En cours | oui |
| `termine` | Terminé | oui |
| `annule` | Annulé | non (sauf épinglé, avec la mention « Annulé ») |

### 6.2 Transitions (actions de la liste et de la fiche, `TournoiResource::actionsStatut`)

| Action | Libellé | Depuis | Vers | Confirmation |
| --- | --- | --- | --- | --- |
| `ouvrir` | « Ouvrir les inscriptions » | brouillon | ouvert | non |
| `demarrer` | « Démarrer le tournoi » | brouillon, ouvert | en_cours | non |
| `terminer` | « Terminer le tournoi » | en_cours | termine | « Le tournoi passe en « Terminé » : résultats et classements restent consultables. » |
| `rouvrir` | « Remettre en cours » | termine | en_cours | non |
| `brouillon` | « Repasser en brouillon » | ouvert, annule | brouillon | « Le tournoi disparaîtra du site. » |
| `annuler` | « Annuler le tournoi » | brouillon, ouvert, en_cours | annule | « Le tournoi n’apparaîtra plus sur le site (sauf s’il est épinglé, avec la mention « Annulé »). Les données sont conservées. » |

Notification : « {nom} : {libellé du statut en minuscules} ».

- Le champ `statut` du formulaire permet **toute** valeur, sans ces garde-fous (voir Q11).
- Passage à `ouvert` (création ou changement) : événement `InscriptionsOuvertes` (alertes).
- `TournoiService::actualiserStatut` (statut déduit des matchs) existe mais **n'est appelé nulle part** (voir Q12).
- `changerStatut` (trait `App\Concerns\changerStatut`) : valide la valeur (« Statut invalide ») puis enregistre.

### 6.3 Ce qui se fige

| Élément | Se fige quand | Source |
| --- | --- | --- |
| `format_competition` | une poule ou un croisement existe | formulaire (désactivé) |
| `mode_elimination` | un croisement existe | formulaire |
| `etapes` | un tirage `publie` existe | formulaire |
| Tirage des poules, génération des matchs, vider les poules | un match de poule est `encours` ou `termine` | `Poules` |
| Suppression d'une poule | elle a des matchs | `Poules` |
| Taille d'une poule | `max_equipe_poule` atteint | `Equipe::booted` |
| Tableau classique | un match à élimination a commencé | `EliminationDirecteService::peutRefaire` |
| Tirage publié d'un tour | un match du tour a commencé, ou le tour suivant existe | `Moteur::refaire` |
| Décisions d'un tour clôturé | toujours (réouverture explicite avec motif) | `Moteur::cloturer` |
| Réouverture d'un tour | le tour suivant existe | `Moteur::rouvrir` |
| Programmation d'un match | il est `encours` ou `termine` | `Programmation::appliquer` |
| Brouillon de tableau final | invisible jusqu'à « Publier le tableau final » | `PhasesFinales` |
| `historique_publie` | modifiable seulement si `termine` | formulaire |
| Suppression du tournoi | possible seulement sans équipe ni match | `actionsStatut` |
| Rappel de tirage | envoyé une fois, sauf changement de `tirage_at` | `Tournoi::booted` |

### 6.4 Mise en avant, épinglage, tournoi actif

- **Mis en avant** (`mis_en_avant`) : un seul à la fois (les autres repassent à `false` à l'enregistrement). Action
  « Tournoi actif du site » visible si ouvert ou en cours et pas déjà mis en avant ; notification « C’est maintenant le
  tournoi actif du site. »
- **Tournoi actif** (`Tournoi::actif()`) : parmi `en_cours` et `ouvert` uniquement : mis en avant d'abord, puis en cours
  avant ouvert, puis date de début la plus récente. Aucun → pas de bouton. Route `/tournoi-actif/{rubrique?}`
  (rubriques `matchs`, `classements`, `equipes`, `phase-finale`, `inscription`, `statistiques`).
- **Épinglé** (`est_epingle`, `ordre_epingle`) : page Tournois et accueil, triés par `ordre_epingle` puis nom,
  **sans filtre de statut** (voir Q13). Colonne « Épinglé » (étoile) dans la liste d'administration.
- Page Tournois : épinglés, puis autres tournois publics non épinglés (en cours, ouverts, puis le reste ; date de début
  décroissante).
- Liste d'administration : tri en cours, ouvert, brouillon, puis le reste ; badge de menu = nombre de tournois ouverts
  ou en cours (« Tournois en cours ou aux inscriptions ouvertes »).

### 6.5 Changement de dates

`Tournoi::booted` (saving) : au premier changement de `date_debut`, les dates d'origine sont gardées
(`date_debut_initiale`, `date_fin_initiale`, `date_changee_at`) ; revenir au jour d'origine efface tout (motif compris).
`changementDate()` (hors tournoi terminé) alimente l'affichage « Reporté » / « Avancé » (`ChangementDate::decrire`).
Annonce proposée depuis la modification (`EditTournoi::actionAnnoncerChangement`, `ProposeAnnonce`).

### 6.6 Fin, historique, palmarès

- Fin d'un tournoi par le moteur : « Désigner le champion » ; hors moteur : « Tour suivant » après la finale. Le statut
  `termine` se met **à la main** (action « Terminer le tournoi »).
- **Historique** (`/historique`, `App\Livewire\Public\Historique`) : tournois `termine` **et** `historique_publie`
  (`scopeDansHistorique`), avec leurs distinctions validées et le `bilan`.
- **Palmarès** (`/palmares`, `App\Livewire\Public\Palmares`, `App\Services\PalmaresService`) : distinctions proposées
  depuis les résultats (champion, finaliste, 3e, meilleur(s) buteur(s), égalité = tous), jamais écrasées, puis validées
  par l'administration ; seules les validées s'affichent ; équipes les plus titrées regroupées par nom.

### 6.7 Éditions passées (archives)

`App\Services\ArchiveTournoi`, page `App\Filament\Pages\TournoisPasses`, `App\Services\FicheTournoi`, guide § 8.

- Création en brouillon avec `est_archive = true`, `max_equipe = 0`, `max_equipe_poule = 4`,
  `nbr_equipe_qualifie_poule = 2`, `format_competition` choisi, `numero_edition` proposé = max + 1.
- 4 étapes : poules et équipes, matchs de poule (toutes les affiches proposées), phase finale en tableau, publication.
  Saisie rapide texte, lecture d'affiche (OCR navigateur, PDF, IA facultative), fiche tournoi (import/export `.txt`).
- Recalcul complet à chaque saisie (`actualiser` : `reparerPoules`, classements, qualifiées = équipes du premier tour
  KO, champion = vainqueur de la finale, dates d'après les matchs).
- Publication (`publier`) : buts sans buteur → « exiger » (refus), « inconnu » (joueur inconnu), « laisser » ; statut
  `termine`. **Aucune alerte, aucun e-mail** (`AlertesPush` ignore `est_archive`).
- Suppression définitive (« Supprimer cette édition », confirmation SUPPRIMER) : réservée à `est_archive`
  (sinon 403).

---

## 7. Validations et messages d'erreur (textes exacts)

### 7.1 Formulaire du tournoi

- Règles Filament : `nom` obligatoire ≤ 255 ; `description` obligatoire ≤ 300 ; `type_tournoi_id`, ville, dates
  obligatoires ; `date_fin` ≥ `date_debut` ; bornes numériques du § 2 ; `organisateur` obligatoire si non Mondialito ;
  `reglement_pdf` PDF ≤ 10 Mo ; `criteres` sans doublon, ≤ 8 ; `etapes` ≤ 10 ; `regles_phases` ≤ 12 ;
  `PrixPaiement::regle()` sur les montants.
- `etapes` : « Configuration incohérente pour N équipes : » + erreurs de `Etapes::valider` (§ 7.3).
- `tableau_final.premier` (si `personnalise`) : chaque erreur de `TableauPersonnalise::erreurs` (§ 7.5).
- Aide d'état : « Le tirage a eu lieu : le format ne peut plus changer. »

### 7.2 Statut

- `validerStatut` : « Statut invalide ».

### 7.3 Étapes (`Etapes::valider`)

- « Ajoutez au moins une étape. »
- « Il faut au moins 2 équipes. »
- « Étape 1 (« {nom} ») : la 1re étape réunit les équipes inscrites. »
- « Étape N (« {nom} ») : choisissez d’où viennent les équipes (vainqueurs, protégées, perdants). »
- « {p} équipe(s) qualifiée(s) directement ne rejoignent jamais la compétition : ajoutez « protégées » à une étape. »
- « Étape N (« {nom} ») : {e} équipe(s) seulement, impossible de jouer un match. »
- « Étape N (« {nom} ») : nombre impair d’équipes ({e}). Ajustez le nombre d’équipes qualifiées directement ou les étapes. »
- « Étape N (« {nom} ») : {p} équipes protégées pour {q} non protégées : deux protégées se rencontreraient. »
- « Étape N (« {nom} ») : le tableau fixe doit utiliser une fois chaque match de l’étape précédente (ex. « 1-4, 2-3 »), avec les seuls vainqueurs. »
- « Étape N (« {nom} ») : {d} qualifiées directement sur {m} vainqueurs, il ne resterait personne pour l’étape suivante. »
- « La dernière étape doit être une finale : 2 équipes, 1 match, un champion (actuellement {e} équipes). »
- « Le match pour la 3e place demande des demi-finales avant la finale. »

### 7.4 Poules et matchs de poule

- `Equipe::booted` : « {Poule X} est complète : {max} équipes au maximum selon le règlement du tournoi. » (bouton
  « Ajouter une équipe » désactivé, info-bulle « Poule complète selon le règlement »).
- `Poules` : « Des matchs de poule ont déjà été joués : le tirage ne peut plus être refait. » ; « Créez d’abord les
  poules. » ; « Tirage effectué. » ; « Des matchs de poule ont déjà été joués : la génération est bloquée pour ne pas
  effacer de résultats. » ; « Des matchs de poule ont déjà été joués. » ; « Poules vidées. » ; « Cette poule a des
  matchs : supprimez-les d’abord. » ; « {n} poule(s) créée(s). »
- `GenerateurMatchsService` : « Tournoi introuvable. » ; « Aucune poule trouvée. Faites d'abord le tirage. » ;
  « Poule(s) insuffisantes : {liste}. Minimum 2 équipes par poule. » ; « Erreur lors de la génération : … » ;
  « {total} matchs générés avec succès ! »
- `ClassementService` : « Erreur lors du calcul : … » ; « Classement recalculé avec succès ! »

### 7.5 Qualification et croisements (poules)

- `QualificationService` : « Le tournoi ne possède aucune poule. » ; « Le tournoi ne possède aucun classement. » ;
  « Nombre d’équipes qualifiées par poule non défini : réglez-le dans les paramètres du tournoi. » ; « Pas assez
  d’équipes classées pour compléter le tableau (N place(s) libre(s)). » ; « Pas assez d’équipes classées pour organiser
  N barrage(s). » ; « La phase de groupes est introuvable : générez d’abord les poules. » ; « Les matchs de barrage ne
  sont pas tous terminés. » ; « {motif} : N équipes à égalité parfaite pour P place(s). Choisissez. » (motif « Places
  libres » ou « Participants au barrage ») ; « Barrage A - B : match nul. Indiquez le vainqueur (tirs au but). » ;
  succès « N équipes qualifiées (dont X par {système}). »
- Fenêtre « Départager les équipes » : « Équipe qualifiée » (radio) ou « Équipes qualifiées (N à cocher) ».
- `CroisementService` : « Phase en cours » / « Les matchs de poules sont incomplets » ; « Phase existe » / « Cette
  phase existe déjà » ; « Duels incomplets » / « Les duels calculés ne couvrent pas tous les qualifiés. » ; « Aucune
  paire » / « Aucun croisement défini. » ; « Nombre invalide » / « Impossible d'avoir une phase éliminatoire avec N
  équipe(s). » ; « Type iconnu » (sic).
- `TableauPersonnalise::erreurs` : « Écrivez les duels du premier tour, par exemple « 1A-2B, 1B-2A, 1C-2D, 1D-2C ». » ;
  « Une même place est utilisée deux fois au premier tour. » ; « Places inconnues pour ce tournoi : … » ; « N duels au
  premier tour : il en faut 1, 2, 4, 8 ou 16 pour arriver à une finale. » ; « Tour N : chaque match du tour précédent
  (1 à M) doit être utilisé une fois, par exemple « 1-3, 2-4 ». »
- `PhasesFinales` (tableau défini) : titre « Tableau défini incomplet » ; corps : les erreurs, ou « Une place du tableau
  (« 1A », « 2B »…) ne correspond à aucune équipe qualifiée. Vérifiez les qualifiés et le tableau dans la fiche du
  tournoi. », ou « Définissez le tableau dans la fiche du tournoi (section Format sportif). »
- Succès : « Croisements préparés en brouillon » / « Vérifiez le tableau ci-dessous, puis cliquez sur « Publier le
  tableau final » (ou « Supprimer ce brouillon »). » ; « Tableau final publié. » ; « Brouillon supprimé. » ; « Phase
  finale supprimée. » ; « Vainqueur enregistré. »
- `PhaseFinaleService::genererTourSuivant` : « Générez d’abord les croisements de la phase finale. » ; « Le champion est
  enregistré : X. » ; « La finale n’a pas encore de vainqueur. » ; « Tous les duels de « {phase} » doivent avoir un
  vainqueur. » ; « Le nombre de vainqueurs (N) ne permet pas un tour suivant automatique. » ; « Le tour « {nom} » existe
  déjà. » ; « {nom} créée : N match(s) à programmer. »

### 7.6 Moteur (tour par tour, étapes)

- « Ce tournoi n’utilise pas l’élimination tour par tour. »
- « La finale est jouée : le tournoi a son champion. »
- « Il faut au moins 2 équipes approuvées. » / « Il ne reste qu’une équipe. »
- « Configuration incohérente avec les équipes approuvées : … »
- « Toutes les étapes prévues ont été jouées. »
- « « {étape} » : N équipe(s), il faut un nombre pair (au moins 2). Vérifiez la configuration des étapes. »
- « Le vainqueur du match N de l’étape précédente n’est pas connu. »
- « Plus d’équipes protégées que d’adversaires possibles. »
- « Ce tirage n’est plus un brouillon. » ; « Un tirage est déjà publié pour ce tour. »
- « Seul un tirage publié peut être refait ; un brouillon se prépare à nouveau. »
- « Indiquez le motif de la modification (il sera public). »
- « Un match de ce tour a commencé : le tirage ne peut plus être modifié. »
- « Le tour suivant existe déjà : ce tirage ne peut plus être modifié. »
- « Le résultat de A – B a changé après la clôture de « {tour} ». Les qualifications validées ne sont pas modifiées automatiquement : rouvrez le tour (avec un motif) pour les recalculer. »
- « N match(s) de « {tour} » ne sont pas terminés et validés. »
- « Match nul sans vainqueur : saisissez les tirs au but de A – B. »
- « Indiquez le motif de la réouverture. » ; « L’étape suivante est publiée : ce tour ne peut plus être rouvert. »
- « La finale n’est pas encore jouée. »
- Succès : « Brouillon prêt : vérifiez l’aperçu, puis publiez. » ; « {nom} publié. » / « Programmez les matchs (date,
  heure, terrain) ci-dessous. » ; « Tirage annulé : un nouveau brouillon est prêt. » ; « Tour rouvert : corrigez les
  résultats, puis préparez le tirage suivant. » ; « Champion : X. »
- Erreurs affichées en notification rouge persistante (première erreur de la `ValidationException`).

### 7.7 Élimination classique

- « Ce tournoi se joue avec des poules : le tableau se tire après les poules. »
- « Ce tournoi se joue tour par tour : préparez le tirage de chaque tour. »
- « Le tableau est déjà tiré. Refaites-le seulement si aucun match n’a commencé. »
- « Il faut entre 2 et 64 équipes approuvées (N aujourd’hui). »
- « Le tableau vient d’être tiré. »
- « Des matchs ont commencé : le tableau ne peut plus être refait. »
- « Indiquez pourquoi le tableau est refait. »
- Fenêtre de tirage : « N équipes approuvées : tableau de T places, premier tour : X, E tête(s) de série exemptée(s) du
  premier tour. Le tirage est définitif dès le premier match ; il est publié sur le site. » (ou « aucune exemption. »)
- Succès : « Tableau tiré : N match(s) créé(s) pour « X ». » / « Programmez leur date dans « Matchs et résultats ». » ;
  « Tableau annulé : vous pouvez le tirer à nouveau. »

### 7.8 Forfaits, programmation, inscriptions

- `ForfaitService` : « Choisissez l’équipe qui déclare forfait. » ; « Le vainqueur doit être l’une des deux équipes du
  match. » ; « Ce match doit avoir un vainqueur : désignez l’équipe qui se qualifie. »
- `Programmation::appliquer` : « Le match {libellé} a commencé : il ne peut pas être reprogrammé. »
- Inscription (`App\Livewire\Tournoi\Inscription`) : refus 403 si le tournoi n'est pas `ouvert` ou s'il ne reste aucune
  place (`max_equipe` − équipes approuvées) ; « Votre inscription est déjà en cours d’envoi. » (anti double clic).
- Rappel du tirage : « Rappel envoyé à N président(s). » / « Aucun président à prévenir pour ce tournoi. »

### 7.9 Éditions passées

- « N but(s) sans buteur : attribuez-les avant de publier (étape « Publier »). »
- « Indiquez les deux scores (ou aucun si le score est inconnu). » ; « Choisissez deux équipes différentes. » ; « Cette
  poule a des matchs : supprimez-les d’abord (étape « Matchs de poule »). » ; « {équipe} a des matchs : retirée de la
  poule, mais gardée dans le tournoi. » ; « Aucun match reconnu sur ce document. » ; « Classement non recalculé » ;
  « Publication impossible » ; « Trop de buteurs » ; « Import impossible ».

---

## 8. Liens avec les autres modules

### 8.1 Équipes et inscriptions

- Inscription en ligne seulement si `statut = ouvert` et places restantes (`max_equipe` − approuvées) ; réservée aux
  présidents validés et administrateurs (lots 32, 35, 60) ; anti double clic (`UneSeuleFois`).
- `montant_inscription` : paiement de l'inscription ; paiement validé → équipe `approuve` (`Equipe::apresPaiementValide`) ;
  inscription abandonnée avant paiement → équipe supprimée si sans match.
- Seules les équipes `approuve` entrent dans les poules, le tableau, le moteur.
- `tete_de_serie` (fiche équipe) → élimination classique.
- Équipe « en lice » (`Equipe::estEnLice`) : utile au contrôle des « mercenaires » (lot 32).
- Annulation d'inscription refusée si l'équipe est déjà placée dans une poule, a des matchs, a des licences, ou si le
  tournoi est `en_cours` ou `termine` (`motifNonAnnulable`).

### 8.2 Licences et effectif

`licences_gratuites`, `prix_licence`, `licences_supplementaires_max` (achat, `Licence::payantesRestantes`),
`max_joueurs_equipe` (effectif, `EffectifService`).

### 8.3 Matchs, feuille de match, programmation

- Tirs au but (`tab_domicile`, `tab_exterieur`), forfaits (`score_forfait`), matchs privés (`est_publie`).
- Programmation en masse : `App\Services\Competition\Programmation` (créneaux, terrains, heure de fin, matchs commencés
  jamais déplacés), `App\Filament\Support\ProgrammationMatchs`, `App\Services\ProgrammationService` (Matchs et
  résultats).
- E-mails aux présidents : `Notifications::programme` (tirage publié), `Notifications::matchs` (programme) ; échecs
  notés dans le journal des e-mails sans bloquer.
- Calendrier des poules : PDF et image (`CalendrierController`), envoi (`EnvoiCalendrier`).

### 8.4 Alertes et e-mails

`InscriptionsOuvertes` (passage à `ouvert`), `MatchCommence` / `MatchTermine` (statut d'un match), rappel du tirage ;
jamais pour une édition passée (`AlertesPush`).

### 8.5 Site public

Pages du tournoi (`/tournois/{slug}/…`) : accueil (`Bienvenue`), matchs, fiche de match, classements, phase finale,
comment se joue, statistiques, équipes, billetterie, votes, licences, inscription ; liste des tournois ; historique ;
palmarès ; SEO (`App\Support\SeoTournoi`, lot 88).

### 8.6 Statistiques, carrières, palmarès

Buts et cartons → statistiques du tournoi, carrières (`App\Services\Carrieres`), distinctions (`PalmaresService`).

---

## 9. Fichiers et classes

| Sujet | Fichiers |
| --- | --- |
| Modèle et cycle de vie | `app/Models/Tournoi.php`, `app/Concerns/changerStatut.php`, `app/Enums/StatutTournoi.php`, `app/Services/TournoiService.php` (non utilisé) |
| Formulaire et actions | `app/Filament/Resources/Tournois/TournoiResource.php`, `…/Pages/CreateTournoi.php`, `EditTournoi.php`, `ViewTournoi.php`, `ListTournois.php`, `resources/views/filament/tournois/*` |
| Migrations | `database/migrations/*create_tournois*`, `*organisation*`, `*mis_en_avant*`, `*vitrine*`, `*vente_licences*`, `*roles*` (2026_12_01_090000), `*format_elimination_directe*` (2026_12_01_120000), `*historique_et_palmares*`, `*moteur_competition*` (2026_12_01_150000), `*tirs_au_but*` (2026_12_02_090000), `*formats_par_etapes*` (2026_12_02_100000), `*tableau_et_archives*` (2026_12_03_100000), `*numero_edition*` (2026_12_03_120000), `*matchs_forfait_prives*`, `*reports_de_dates*`, `*tirage_au_sort*` |
| Enums | `ChoixDerniereEquipe`, `SystemeCroisement`, `TypePhase`, `StatutPhase`, `StatutFixture`, `StatutEquipe`, `TypeCroisementEliminatoire`, `TypeCarton` |
| Poules | `app/Filament/Pages/Poules.php`, `app/Services/TiragePouleService.php`, `GenerateurMatchsService.php`, `ClassementService.php`, `app/Models/Equipe.php` (plafond) |
| Qualification et croisements | `app/Services/QualificationService.php`, `SystemesCroisement.php`, `TableauPersonnalise.php`, `CroisementService.php`, `TypeCroisementService.php`, `PhaseFinaleService.php`, `app/Support/FormatTournoi.php` |
| Élimination classique | `app/Services/EliminationDirecteService.php` |
| Moteur | `app/Services/Competition/Moteur.php`, `Etapes.php`, `Criteres.php`, `Regles.php`, `Departage.php`, `Statistiques.php`, `Programmation.php`, `Notifications.php` ; modèles `Tirage`, `DecisionQualification`, `JournalCompetition` |
| Administration de la compétition | `app/Filament/Pages/PhasesFinales.php`, `Classements.php`, `TournoisPasses.php`, `app/Filament/Support/ChoixTournoi.php`, `ProgrammationMatchs.php` |
| Matchs | `app/Models/Fixture.php` (`exigeVainqueur`, `vainqueurId`, recalcul), `app/Services/ForfaitService.php` |
| Tirage (communication) | `app/Services/RappelTirage.php`, `app/Mail/RappelTirage.php`, commande `tirage:rappels`, `resources/views/components/ms/rappel-tirage.blade.php` |
| Public | `app/Livewire/Tournoi/*` (`Schema`, `PhaseFinale`, `ClassementsPoule`, `Matchs`, `Inscription`…), `app/Support/SchemaTournoi.php`, composants `x-ms.schema-tournoi`, `x-ms.schema-elimination`, `x-ms.regles-elimination`, `app/Livewire/Public/Tournois.php`, `Historique.php`, `Palmares.php` |
| Archives et palmarès | `app/Services/ArchiveTournoi.php`, `FicheTournoi.php`, `PalmaresService.php`, `app/Support/Editions/Edition9.php`, `resources/fiches/*` |
| Documentation | `docs/GUIDE_FORMATS_TOURNOIS.md`, `docs/GUIDE_ADMINISTRATION.md`, `IMPLEMENTATION_PROGRESS.md` (lots 33, 34, 36, 44, 48, 62, 71, 72, 74 à 78, 81) |
| Tests | `tests/Feature/MoteurCompetitionTest.php`, `FormatChallengeTest.php`, `Lot33QualificationTest.php`, `Lot34SchemaTest.php`, `Lot36TabCroisementsTest.php`, `Lot44MatchsAdminTest.php`, `Lot48TirageTest.php`, `Lot62EliminationDirecteTest.php`, `Lot74TableauDefiniTest.php`, `Lot74TournoisPassesTest.php`, `Lot76EditionsPasseesTest.php`, `Lot81FicheTournoiTest.php` |

---

## 10. Cas particuliers et pièges

1. **Deux valeurs par défaut pour les qualifiés par poule** : 2 dans le formulaire, 3 en base. Un tournoi créé hors
   formulaire (import, script) aura 3.
2. **`max_equipe` change de sens** : maximum 64 en élimination, sans maximum en poules ; il sert aussi à la validation
   des étapes dans le formulaire, mais le moteur revalide sur les équipes **approuvées** au tour 1.
3. **Le format se fige dès la création des poules**, même sans tirage, alors que le message dit « Le tirage a eu
   lieu ».
4. **Le tirage des poules passe par le plafond de poule** (`Equipe::booted`) sans vider les placements d'abord : si des
   équipes sont déjà placées, une poule peut être jugée « complète » pendant le tirage (à vérifier, Q10).
5. **`Fixture::insert`** (génération des matchs de poule) ne déclenche pas les événements du modèle : le classement
   n'est recalculé que parce que la page Poules appelle `recalculer()` ensuite.
6. **Double forfait en poule** : `ClassementService` compte une défaite pour les deux (0 point), mais `Statistiques`
   (utilisé par `Departage` pour **ordonner** la poule) compte un nul (1 point chacun) sauf vainqueur désigné. Les
   points affichés et l'ordre peuvent donc diverger (Q14).
7. **Cartons « 2e jaune »** : le classement de poule ne compte que `jaune` et `rouge` (le type `jaune_rouge` n'entre
   dans aucune colonne), tandis que `Statistiques` le range avec les rouges et applique le barème `jaune_rouge`.
8. **Barème fair-play des places libres** fixe (jaune 1, rouge 3), indépendant de `bareme_fair_play` (Q8).
9. **Matchs en cours comptés** dans le classement de poule (statut `encours` avec scores) : voulu (« matchs en cours
   compris, comme avant »).
10. **Exemption ≠ victoire** : une exemption a un `gagnant_id` sans match ; l'affichage public ne doit pas en déduire un
    champion (bug corrigé au lot 62).
11. **`dernier_recours = aucun`** : libellé « Aucun (ordre d'inscription) », mais le code garde l'ordre d'entrée du tri
    (ids croissants à l'entrée) ; aucune règle explicite « ordre d'inscription » (Q6).
12. **Qualification directe plafonnée** à (vainqueurs − 1) dans le moteur, alors que la validation exige déjà moins que
    le nombre de matchs.
13. **Repêchage et `refaire`** : refaire un tirage annule le repêchage (décision remise à `eliminee`), qui sera
    recalculé.
14. **Petite finale et classement final** : la petite finale n'a pas de `numero_tour` ; elle est clôturée à part par
    `terminer`.
15. **`regles_phases` sans 16es ni 32es** : ces tours tombent sur `tour_N` ou les règles générales.
16. **Le système d'affrontement choisi dans la fenêtre « Générer les croisements »** remplace celui de la fiche
    (`systeme_croisement` est réécrit).
17. **Les épinglés s'affichent quel que soit le statut**, y compris brouillon (Q13).
18. **Le statut est libre dans le formulaire** : on peut passer de « Terminé » à « Brouillon » sans les confirmations
    des actions (Q11).
19. **`prolongations_tab`** n'a aucun effet propre : il n'y a pas de saisie de score de prolongation séparée (Q7).
20. **Places libres de plus de 32 qualifiés** : `placesPour` plafonne à 32 ; au-delà, des qualifiés seraient en trop
    (Q15).
21. **Matchs privés** (`est_publie = false`) : masqués partout sur le site, y compris les matchs d'un tableau en
    brouillon ; la fiche d'un match privé renvoie 404 aux non-administrateurs.

---

## 11. Bugs déjà corrigés (à ne pas réintroduire)

| Lot / date | Bug | Correction |
| --- | --- | --- |
| Audit lot 10 (29/11/2026) | Classement de poule recalculé seulement à la saisie d'un but ou d'un carton ; un 0-0 terminé n'était pas compté | Recalcul à chaque changement de statut, de score ou de poule d'un match de poule, et à sa suppression (`Fixture::booted`) |
| Audit lot 10 | « Supprimer les croisements » ne faisait rien (erreur JavaScript) | Corrigé, avec confirmation |
| Audit lot 10 | Minute de but inventée au hasard si le champ était vide | Minute laissée vide, validation |
| Lot 11 et suivants | Contre son camp compté pour l'équipe du buteur (priorité de `xor`) | Corrigé |
| Lot 44 | Une poule pouvait dépasser `max_equipe_poule` depuis l'administration | Contrôle dans `Equipe::booted` |
| Lot 62 | Le tableau public affichait un « Champion » avant la finale (une exemption passait pour un vainqueur) | Corrigé |
| Lot 72 | Requalification silencieuse après correction d'un score | Refus, journal `incoherence`, réouverture avec motif |
| Lot 75 | « Supprimer le brouillon » (tirage tour par tour / Challenge) ne faisait rien (statut non modifiable en masse) | `forceFill` + journal ; boutons placés dans la boîte du brouillon |
| Lot 76 | Une équipe changeait de poule lors d'un import d'édition passée | Plus de déplacement |
| Lot 77 | Classements à 0 : équipes déplacées dans une autre poule par d'anciens imports, leurs matchs ignorés | `ArchiveTournoi::reparerPoules`, lignes orphelines supprimées, erreurs affichées |
| Lot 78 | Le schéma en iframe gardait le premier tournoi (`wire:ignore` sans clé) | Clé par tournoi |
| Lot 78 | Éditions passées : une qualifiée pouvait être classée derrière une non-qualifiée | Qualifiée toujours devant dans sa poule |
| Lot 1 (doublons) | Doublons de « Discipline / format » | Fusion par migration, index unique |

---

## 12. Questions ouvertes

- **Q1.** `type_tournoi_id` (« Discipline / format ») et la table `type_tournois` (`format`) n'influencent pas le
  moteur. Faut-il, en SaaS, relier la discipline au format (durée des matchs, points par victoire…) ?
- **Q2.** `nbr_equipe_qualifie_poule` : défaut 2 (formulaire) contre 3 (base). Lequel retenir ?
- **Q3.** `regles_phases` ne propose ni `seizieme_finale` ni `trente_deuxieme_finale`, alors que ces tours existent.
  Oubli ou choix ?
- **Q4.** `photo1` et `photo2` sont dans la table mais absents du formulaire. À supprimer ou à garder ?
- **Q5.** « La fonctionnalité ajoutée après le Challenge » : le code et l'historique désignent le **tableau final
  défini par l'organisation** (lot 74). Si c'est le **format personnalisé** qui est visé, il est décrit au § 3.5
  (livré avec le Challenge, lot 72).
- **Q6.** `dernier_recours = aucun` (« ordre d'inscription ») : aucun critère « ordre d'inscription » n'est codé ;
  l'ordre résulte du tri par id. À formaliser ?
- **Q7.** `prolongations_tab` : aucun traitement distinct de `tirs_au_but` (pas de score de prolongation). Faut-il le
  modéliser ?
- **Q8.** Le fair-play des places libres (`ChoixDerniereEquipe::FairPlay`) utilise un barème fixe 1/3, pas
  `bareme_fair_play`. Unifier ?
- **Q9.** Le moteur crée la petite finale à la publication de toute finale si `petite_finale` est vrai, même en tour
  par tour où le réglage n'est pas affiché. Comportement à garder ?
- **Q10.** Tirage des poules : générateur `shuffle` non tracé, aucune trace conservée (contrairement aux autres
  tirages) ; interaction possible avec le plafond de poule si des équipes sont déjà placées (§ 10.4).
- **Q11.** Le champ `statut` du formulaire permet n'importe quelle transition. Faut-il le retirer au profit des seules
  actions ?
- **Q12.** `TournoiService::actualiserStatut` n'est appelé nulle part. À supprimer ou à brancher ?
- **Q13.** Les tournois épinglés s'affichent même en brouillon. Voulu ?
- **Q14.** Double forfait en poule : points affichés (0) et ordre de classement (calculé avec 1 point) divergent.
- **Q15.** Plus de 32 qualifiés après les poules : comportement non prévu (`placesPour` plafonne à 32 ;
  `CroisementService` n'accepte que 2 à 32).
- **Q16.** `CroisementService::nombreEquipePourEliminatoire` prend toutes les équipes du tournoi (sans filtre de statut)
  quand il n'y a pas de phase de groupes. Ce chemin est-il encore utilisé depuis le lot 62 ?
- **Q17.** L'inscription compte les places restantes sur les seules équipes approuvées : plusieurs équipes en attente
  peuvent dépasser `max_equipe`. Voulu ?
