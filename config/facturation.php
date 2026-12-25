<?php

/*
| Facturation des organisateurs (cahier des charges : commission et abonnement facturés chaque mois). Éteinte tant que
| la saison pilote dure : rien n'est facturé ni suspendu. Les prix se règlent dans la console, jamais ici.
*/

return [

    'active' => (bool) env('FACTURATION_ACTIVE', false),

    // Jours entre l'émission d'une facture et son échéance.
    'echeance_jours' => (int) env('FACTURATION_ECHEANCE_JOURS', 7),

    // Jours de grâce après l'échéance, avant la suspension de la gestion.
    'grace_jours' => 7,

    // Lien de paiement Wave Business de la plateforme, où les organisateurs paient leurs factures.
    'wave_lien' => env('PLATEFORME_WAVE_LIEN'),

    // Coordonnées affichées sur les factures et la page d'aide.
    'emetteur' => env('PLATEFORME_EMETTEUR', env('MARQUE_NOM', env('APP_NAME'))),
    'adresse' => env('PLATEFORME_ADRESSE'),

    // Numéro WhatsApp du support, au format international sans « + ».
    'whatsapp' => env('PLATEFORME_WHATSAPP'),

];
