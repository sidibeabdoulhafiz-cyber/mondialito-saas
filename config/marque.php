<?php

/*
| Charte graphique du SaaS : nom, logo, couleurs et police, réglables ici (ou dans .env) sans toucher aux pages.
| C'est le seul fichier à changer quand la charte du graphiste arrive.
|
| Logo : déposer les fichiers dans public/images/marque/ (SVG ou PNG). Tant qu'ils manquent, le nom s'affiche.
| Couleurs : en hexadécimal (#RRGGBB), reprises de Mondialito Sports en attendant la charte. Une organisation qui a sa
| propre couleur (tirée de son logo) l'utilise dans son espace et sur son site ; sinon, ce sont les couleurs du SaaS.
*/

return [

    'nom' => env('MARQUE_NOM', env('APP_NAME', 'Mondialito SaaS')),

    'logo' => env('MARQUE_LOGO', 'images/marque/logo.svg'),

    'logo_sombre' => env('MARQUE_LOGO_SOMBRE', 'images/marque/logo-sombre.svg'),

    'favicon' => env('MARQUE_FAVICON', 'images/marque/favicon.png'),

    'couleurs' => [
        // Couleur principale : boutons, liens, menus de l'espace organisateur et de la plateforme.
        'principale' => env('MARQUE_COULEUR_PRINCIPALE', '#0C00FF'),

        // Couleur de l'espace équipe (présidents), pour le distinguer de l'espace organisateur.
        'equipe' => env('MARQUE_COULEUR_EQUIPE', '#000A67'),

        // Fond foncé des pages publiques : haut et bas de page, bandeaux, titres.
        'nuit' => env('MARQUE_COULEUR_NUIT', '#000A67'),

        // Accent, posé sur le fond foncé : scores, étiquettes, bouton du tournoi.
        'accent' => env('MARQUE_COULEUR_ACCENT', '#FEF503'),
    ],

    // Police : son nom, et la feuille de style qui la déclare (fichiers servis par le site, dans public/fonts).
    'police' => [
        'nom' => env('MARQUE_POLICE', 'Barlow'),
        'css' => env('MARQUE_POLICE_CSS', 'css/barlow.css'),
    ],

];
