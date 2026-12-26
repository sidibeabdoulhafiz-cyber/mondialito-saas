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
| Couleur principale (organisateur, plateforme) | `MARQUE_COULEUR_PRINCIPALE` (#RRGGBB) |
| Couleur de l'espace équipe | `MARQUE_COULEUR_EQUIPE` (#RRGGBB) |

Tant qu'un logo manque, le nom s'affiche à sa place.

## Marque par organisation (prête pour les versions suivantes)

- Chaque organisation a un `logo` et une `couleur` (table `organisations`).
- `Organisation::definirLogo($chemin)` pose le logo et en tire la couleur dominante (`App\Support\Marque::couleurDominante`).
- Ses espaces (organisateur, équipe) prennent alors cette couleur au lieu de celle du SaaS (middleware `AppliquerLaCharte`), et son logo remplace celui du SaaS.
- Son espace public reçoit la variable CSS `--couleur-principale` et affiche son logo.
- L'organisateur envoie son logo dans le profil de son organisation.
