<?php

namespace App\Filament\Support;

use App\Support\Marque;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;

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
            // Navigation rapide : seule la page change, le menu reste. Un changement d'espace, un fichier, une facture ou la
            // caméra du contrôle (permission donnée page par page) demandent une vraie page.
            ->spa()
            ->spaUrlExceptions(fn (): array => [
                url('/'), url('/storage/*'), url('/factures/*'), '*.pdf', '*/recu', '*/fichier', '*/controle*', '*/affiches/*/*', url('/plateforme/identites/*/*'), url('/billets*'),
                ...array_merge(...array_map(fn (string $autre): array => [url('/'.$autre), url('/'.$autre.'/*')], array_values(array_diff(['organisateur', 'espace', 'plateforme'], [$panel->getPath()])))),
            ])
            ->navigationGroups(array_map(fn (Rubrique $rubrique): NavigationGroup => NavigationGroup::make($rubrique->value)->collapsed($rubrique === Rubrique::Reglages), $rubriques))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => app(Vite::class)('resources/js/espaces.js'))
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => view('filament.habillage', ['teintes' => Marque::teintes(Filament::getTenant())])->render());
    }
}
