<?php

namespace App\Filament\Organisateur\Widgets;

use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use App\Support\OrganisationCourante;
use Filament\Widgets\Widget;

/**
 * Haut du tableau de bord : le jour, l'organisation, et les deux gestes les plus courants.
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
        $organisation = app(OrganisationCourante::class)->get();

        return [
            'titre' => $organisation->nom,
            'liens' => array_filter([
                'Créer un tournoi' => TournoiResource::canCreate() ? TournoiResource::getUrl('index', ['action' => 'assistant']) : null,
                'Voir ma page publique' => $organisation->statut === StatutOrganisation::Active ? route('organisation.accueil', ['organisation' => $organisation->slug]) : null,
            ]),
        ];
    }
}
