<?php

namespace App\Filament\Support;

use App\Support\Marque;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\View\PanelsRenderHook;

/**
 * Habillage commun des trois espaces de gestion, tiré de config/marque.php : police, couleurs (celles de l'organisation
 * quand on est chez elle), menu rangé par rubriques. Le dessin est dans public/css/espaces.css.
 */
final class Habillage
{
    /**
     * @param  list<Rubrique>  $rubriques
     */
    public static function poser(Panel $panel, array $rubriques = []): Panel
    {
        return $panel
            ->font((string) config('marque.police.nom'), Marque::police(), LocalFontProvider::class)
            ->darkMode(false)
            ->navigationGroups(array_map(fn (Rubrique $rubrique): NavigationGroup => NavigationGroup::make($rubrique->value)->collapsed($rubrique === Rubrique::Reglages), $rubriques))
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => view('filament.habillage', ['teintes' => Marque::teintes(Filament::getTenant())])->render());
    }
}
