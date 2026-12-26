<?php

return [

    // Nombre de sauvegardes quotidiennes de la base gardées (cahier des charges : 30 jours).
    'garder' => 30,

    // Nombre d'archives hebdomadaires des fichiers envoyés (photos, logos, reçus) gardées : quatre semaines.
    'garder_fichiers' => 4,

    // Disque (config/filesystems.php) qui reçoit une copie hors du serveur. Vide : aucune copie.
    'disque_copie' => env('SAUVEGARDE_DISQUE_COPIE'),

    // MySQL : base vide, à part, où la dernière sauvegarde est rechargée chaque mois pour l'essayer, puis vidée.
    'base_essai' => env('SAUVEGARDE_BASE_ESSAI'),

];
