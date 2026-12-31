<?php

namespace App\Filament\Organisateur\Resources\Affiches\Pages;

use App\Enums\TypeAffiche;
use App\Filament\Organisateur\Pages\Abonnement;
use App\Filament\Organisateur\Resources\Affiches\AfficheResource;
use App\Support\Affiches\Studio;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Galerie : chaque affiche dans tous ses modèles, aux couleurs de l'organisateur, avec des équipes d'exemple.
 */
class ModelesDAffiches extends Page
{
    protected static string $resource = AfficheResource::class;

    protected static ?string $title = 'Modèles d’affiches';

    protected static ?string $breadcrumb = 'Modèles';

    protected string $view = 'filament.organisateur.modeles-d-affiches';

    #[Url]
    public string $type = 'match';

    public function mount(): void
    {
        abort_unless(AfficheResource::canViewAny(), 403);
    }

    public function getSubheading(): ?string
    {
        return 'Des exemples à vos couleurs. Choisissez-en un, puis ajoutez votre match.';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $types = Studio::types(Filament::getTenant());
        $type = isset($types[$this->type]) ? $this->type : (string) array_key_first($types);

        return ['types' => $types, 'actuel' => $type, 'modeles' => AfficheResource::modeles(TypeAffiche::tryFrom($type)), 'abonnement' => Abonnement::canAccess() ? Abonnement::getUrl() : null];
    }

    public function utiliser(int $modele): string
    {
        return AfficheResource::getUrl('index', ['action' => 'creer', 'actionArguments' => ['type' => $this->type, 'modele_affiche_id' => $modele]]);
    }
}
