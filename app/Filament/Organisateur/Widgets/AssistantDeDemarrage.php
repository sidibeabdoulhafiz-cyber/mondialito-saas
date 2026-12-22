<?php

namespace App\Filament\Organisateur\Widgets;

use App\Models\Organisation;
use App\Support\OrganisationCourante;
use App\Support\Organisations\Demarrage;
use App\Support\Organisations\Staff;
use Filament\Widgets\Widget;

/**
 * Assistant de démarrage sur le tableau de bord : disparaît quand tout est fait, ou quand on le masque.
 */
class AssistantDeDemarrage extends Widget
{
    protected string $view = 'filament.organisateur.assistant-de-demarrage';

    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $organisation = app(OrganisationCourante::class)->get();

        return $organisation !== null && Staff::peutGerer(auth()->user(), $organisation)
            && $organisation->demarrage_masque_at === null && ! Demarrage::estTermine($organisation);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $etapes = Demarrage::etapes($this->organisation());

        return ['etapes' => $etapes, 'faites' => collect($etapes)->where('fait', true)->count()];
    }

    public function masquer(): void
    {
        abort_unless(Staff::peutGerer(auth()->user(), $this->organisation()), 403);
        $this->organisation()->forceFill(['demarrage_masque_at' => now()])->save();
        $this->redirect(filament()->getUrl());
    }

    private function organisation(): Organisation
    {
        return app(OrganisationCourante::class)->get();
    }
}
