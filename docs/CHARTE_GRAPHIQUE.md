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

- Couleurs des panneaux Filament : `app/Providers/Filament/*PanelProvider.php` (`->colors([...])`)
- Thème du site public : `resources/css/app.css` (variables Tailwind)
- Nom de l'application : `APP_NAME` dans `.env`
