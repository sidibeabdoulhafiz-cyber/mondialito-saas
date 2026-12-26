<?php

/*
| Site de démonstration : données fictives, remises à zéro chaque nuit. Il faut APP_ENV=demo ET DEMO_ACTIVE=true : la
| remise à zéro efface toute la base, elle ne doit jamais pouvoir se lancer ailleurs.
*/

return [

    'active' => (bool) env('DEMO_ACTIVE', false),

];
