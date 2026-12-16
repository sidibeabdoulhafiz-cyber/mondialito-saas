<?php

/*
| Charte graphique du SaaS : nom, logo et couleurs, réglables ici (ou dans .env) sans toucher au code.
|
| Logo : déposer les fichiers dans public/images/marque/ (SVG ou PNG). Tant qu'ils manquent, le nom s'affiche.
| Couleurs : en hexadécimal (#RRGGBB). Une organisation qui a sa propre couleur (tirée de son logo) l'utilise
| dans son espace ; sinon, ce sont les couleurs du SaaS.
*/

return [

    'nom' => env('MARQUE_NOM', env('APP_NAME', 'Mondialito SaaS')),

    'logo' => env('MARQUE_LOGO', 'images/marque/logo.svg'),

    'logo_sombre' => env('MARQUE_LOGO_SOMBRE', 'images/marque/logo-sombre.svg'),

    'favicon' => env('MARQUE_FAVICON', 'images/marque/favicon.png'),

    'couleurs' => [
        // Couleur principale : boutons, liens, menus de l'espace organisateur et de la plateforme.
        'principale' => env('MARQUE_COULEUR_PRINCIPALE', '#F59E0B'),

        // Couleur de l'espace équipe (présidents), pour le distinguer de l'espace organisateur.
        'equipe' => env('MARQUE_COULEUR_EQUIPE', '#3B82F6'),
    ],

];
