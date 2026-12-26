<?php

/*
| SMS. Aucun prestataire n'est encore choisi : « test » écrit le SMS dans le journal du site sans rien envoyer, et ne
| fonctionne jamais en production. Vide : aucun SMS. Un prestataire s'ajoute avec une classe EnvoiSms.
*/

return [

    'fournisseur' => env('SMS_FOURNISSEUR'),

    // Indicatif ajouté aux numéros nationaux à 10 chiffres.
    'indicatif' => env('SMS_INDICATIF', '225'),

];
