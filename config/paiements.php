<?php

/*
| Paiement en ligne. Tant qu'aucun prestataire n'est branché, seul le paiement de test existe : il ne déplace aucun
| argent et ne fonctionne jamais en production, même s'il y est activé par erreur.
*/

return [

    'test' => (bool) env('PAIEMENT_TEST', false),

    // Plus petit montant payable en ligne, en F CFA (cahier des charges).
    'minimum' => 200,

];
