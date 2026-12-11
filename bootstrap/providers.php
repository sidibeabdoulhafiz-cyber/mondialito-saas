<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\EquipePanelProvider;
use App\Providers\Filament\OrganisateurPanelProvider;
use App\Providers\Filament\PlateformePanelProvider;

return [
    AppServiceProvider::class,
    OrganisateurPanelProvider::class,
    EquipePanelProvider::class,
    PlateformePanelProvider::class,
];
