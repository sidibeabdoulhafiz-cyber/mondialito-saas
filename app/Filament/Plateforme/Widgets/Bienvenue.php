<?php

namespace App\Filament\Plateforme\Widgets;

use App\Filament\Plateforme\Resources\Organisations\OrganisationResource;
use App\Support\Marque;
use Filament\Widgets\Widget;

/**
 * Haut du tableau de bord de la plateforme.
 */
class Bienvenue extends Widget
{
    protected string $view = 'filament.bienvenue';

    protected static bool $isLazy = false;

    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return ['titre' => Marque::nom(), 'liens' => ['Organisations' => OrganisationResource::getUrl('index'), 'Voir le site' => url('/')]];
    }
}
