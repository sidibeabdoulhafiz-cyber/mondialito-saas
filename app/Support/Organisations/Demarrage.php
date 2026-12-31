<?php

namespace App\Support\Organisations;

use App\Enums\RoleOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Pages\AccesEtVisibilite;
use App\Filament\Organisateur\Pages\Staff as PageStaff;
use App\Filament\Organisateur\Resources\PagesLegales\PageLegaleResource;
use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use App\Models\Organisation;
use App\Models\PageLegale;
use App\Models\Tournoi;
use Filament\Facades\Filament;

/**
 * Assistant de démarrage : les étapes d'une nouvelle organisation, cochées d'après ce qui est réellement fait.
 */
final class Demarrage
{
    /**
     * @return list<array{titre: string, aide: string, fait: bool, facultatif: bool, lien: ?string}>
     */
    public static function etapes(Organisation $organisation): array
    {
        $staff = array_map(fn (RoleOrganisation $role): string => $role->value, RoleOrganisation::rolesStaff());

        return [
            ['titre' => 'Compléter votre profil', 'aide' => 'Téléphone, ville et logo : votre espace prend la couleur du logo.', 'facultatif' => false,
                'fait' => filled($organisation->telephone) && filled($organisation->ville) && filled($organisation->logo), 'lien' => Filament::getTenantProfileUrl()],
            ['titre' => 'Faire valider votre accès', 'aide' => 'La plateforme examine votre demande avant d’ouvrir vos pages au public.', 'facultatif' => false,
                'fait' => $organisation->valide_at !== null || $organisation->statut->estVisibleDuPublic(), 'lien' => AccesEtVisibilite::getUrl()],
            ['titre' => 'Créer votre premier tournoi', 'aide' => 'L’assistant de création propose des modèles prêts à l’emploi.', 'facultatif' => false,
                'fait' => Tournoi::query()->exists(), 'lien' => TournoiResource::getUrl('index', ['action' => 'assistant'])],
            ['titre' => 'Ouvrir les inscriptions', 'aide' => 'Le tournoi devient visible et les présidents inscrivent leurs équipes.', 'facultatif' => false,
                'fait' => Tournoi::query()->where('statut', '!=', StatutTournoi::Brouillon)->exists(), 'lien' => TournoiResource::getUrl('index')],
            ['titre' => 'Ajouter votre staff', 'aide' => 'Gestionnaires de match et contrôleurs.', 'facultatif' => true,
                'fait' => $organisation->membres()->wherePivotIn('role', $staff)->count() > 1, 'lien' => PageStaff::getUrl()],
            ['titre' => 'Relire vos pages légales', 'aide' => 'Des textes sont déjà proposés : adaptez-les.', 'facultatif' => true,
                'fait' => PageLegale::query()->exists(), 'lien' => PageLegaleResource::getUrl('index')],
        ];
    }

    public static function estTermine(Organisation $organisation): bool
    {
        return collect(self::etapes($organisation))->where('facultatif', false)->every(fn (array $etape): bool => $etape['fait']);
    }
}
