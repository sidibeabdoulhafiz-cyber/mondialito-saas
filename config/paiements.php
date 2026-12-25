<?php

/*
| Paiement en ligne. Chaque organisation encaisse sur son propre compte, réglé dans son espace (« Encaissement »). Sans
| compte, le paiement de test sert à essayer : il ne déplace aucun argent et ne fonctionne jamais en production.
*/

return [

    'test' => (bool) env('PAIEMENT_TEST', false),

    // Plus petit montant payable en ligne, en F CFA (cahier des charges).
    'minimum' => 200,

    // Pays transmis au prestataire.
    'pays' => env('PAIEMENT_PAYS', 'CI'),

];
