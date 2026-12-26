<?php

return [

    // Adresses prévenues si la base ne répond plus (séparées par des virgules). Sinon : les super administrateurs.
    'emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('SURVEILLANCE_EMAILS'))))),

    // Numéro prévenu par SMS, quand un prestataire est réglé.
    'telephone' => env('SURVEILLANCE_TELEPHONE'),

    // Une panne qui dure est rappelée après ce nombre d'heures.
    'rappel_heures' => 6,

    // Version en ligne : écrite par la mise en ligne.
    'fichier_version' => base_path('VERSION'),

];
