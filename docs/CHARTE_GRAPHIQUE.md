# Charte graphique — en attente

À compléter dès réception des éléments.

## Éléments attendus

- [ ] Nom commercial du SaaS (distinct ou non de « Mondialito Sports »)
- [ ] Logo (versions claire, sombre, icône d'application)
- [ ] Couleurs : primaire, secondaire, accent, succès, alerte, erreur
- [ ] Typographies (titres, texte)
- [ ] Ton et style des illustrations / photos

## Orientation déjà fixée

- **Mobile d'abord** : Android d'entrée de gamme, réseau 3G, utilisation au bord du terrain.
- Contrastes conformes WCAG 2.2 niveau AA sur les parcours publics.
- Chaque organisation pourra appliquer son logo et ses couleurs sur son espace (marque par organisation) :
  la charte de la plateforme sert de thème par défaut.

## Inspirations UI / UX (SaaS mobile)

- Pinterest : https://fr.pinterest.com/search/pins/?q=saas%20ui%20design%20mobile
- Dribbble : https://dribbble.com/search/saas-design-mobile

## Où brancher la charte dans le code

Tout se règle dans `config/marque.php` (ou dans `.env`), sans toucher au code :

| Élément | Où le mettre |
|---|---|
| Nom du SaaS | `MARQUE_NOM` (sinon `APP_NAME`) |
| Logo clair, logo sombre, icône | fichiers dans `public/images/marque/` : `logo.svg`, `logo-sombre.svg`, `favicon.png` (noms changeables par `MARQUE_LOGO`, `MARQUE_LOGO_SOMBRE`, `MARQUE_FAVICON`) |
| Couleur principale (boutons, liens) | `MARQUE_COULEUR_PRINCIPALE` (#RRGGBB) |
| Couleur de l'espace équipe | `MARQUE_COULEUR_EQUIPE` (#RRGGBB) |
| Fond foncé et couleur d'accent des pages publiques | `couleurs.nuit` et `couleurs.accent` |
| Police | `police.nom`, `police.css` (feuille `public/css/barlow.css`, fichiers dans `public/fonts/`) |

En attendant la charte : bleu, bleu nuit, jaune et police Barlow de Mondialito. L'habillage est dans `public/css/site.css` (pages publiques) et `public/css/espaces.css` (espaces de gestion) (aucune
couleur de marque n'y est écrite) et les animations, faites avec GSAP, dans `resources/js/site.js`.

Tant qu'un logo manque, le nom s'affiche à sa place.

## Règles de dessin (« tableau d'affichage de stade »)

Elles valent pour le site public et les espaces de gestion, quelle que soit la couleur.

- **Aplats** : pas de dégradé ni d'effet de verre. Le décor, ce sont les lignes du terrain (rond central, ligne médiane).
- **Couleur** : `--vif` pour les bandeaux, le bouton principal et l'élément actif ; `--nuit` pour les titres et les scores ; `--accent` en fond, ou en texte sur `--nuit` seulement. Texte blanc sur `--vif`.
- **Barre du haut et menu blancs** : la couleur est gardée pour ce qui compte.
- **Angles** : 8 px pour les cartes, 4 px pour les boutons et les champs.
- **Listes et tableaux** : un filet de 3 px au-dessus, des lignes fines entre les rangs, pas une boîte par ligne.
- **Titres et chiffres** : graisse 800, serrés ; scores en grand.
- **Un seul bouton plein par groupe** ; les actions d'une ligne de tableau sont au trait.
- **Au téléphone, une ligne de tableau de gestion devient une fiche** : libellé à gauche, valeur à droite, boutons toujours visibles.
- **Titres à la française** : une majuscule au premier mot seulement.
- **Cibles** : 44 px au moins. **Mouvement** : GSAP, court, coupé si « réduire les animations » est activé.

## Marque par organisation (prête pour les versions suivantes)

- Chaque organisation a un `logo` et une `couleur` (table `organisations`).
- `Organisation::definirLogo($chemin)` pose le logo et en tire la couleur dominante (`App\Support\Marque::couleurDominante`).
- Ses espaces (organisateur, équipe) prennent alors cette couleur au lieu de celle du SaaS (middleware `AppliquerLaCharte`), et son logo remplace celui du SaaS.
- Son espace public reçoit les variables CSS `--nuit`, `--vif`, `--accent` et `--couleur-principale`, et affiche son logo.
- L'organisateur envoie son logo dans le profil de son organisation.

## Marque par tournoi

- Chaque tournoi a son `logo` et sa `couleur` (tirée du logo, ou choisie). Sans eux, il prend ceux de l'organisation.
- `App\Support\Marque::pour($organisation, $tournoi)` donne la charte à utiliser : pages, visuels, affiches, billets, écran TV.
- Une page publique d'un tournoi reçoit `tournoiDeLaPage` de son contrôleur : le gabarit ne lit que cette variable.
- Partenaires, annonces, carrousel et thème graphique : ceux du tournoi, plus ceux marqués « Tous les tournois ». Jamais ceux d'un autre.
