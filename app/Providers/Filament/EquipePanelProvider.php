<?php

namespace App\Providers\Filament;

use App\Filament\Equipe\Pages\MonEspace;
use App\Http\Middleware\AppliquerLaCharte;
use App\Http\Middleware\DefinirOrganisationCouranteFilament;
use App\Models\Organisation;
use App\Support\Comptes\DoubleAuthentification;
use App\Support\Marque;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Espace des présidents d'équipe : demande de présidence, inscription des équipes, effectifs.
 */
class EquipePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('equipe')
            ->path('espace')
            // Seulement sur le domaine principal : jamais sous l'adresse d'une organisation.
            ->domain(config('app.domaine'))
            ->login()
            ->passwordReset()
            // Facultative ici, mais le code est demandé à qui l'a activée : sinon cet espace la contournerait.
            ->multiFactorAuthentication(DoubleAuthentification::application())
            ->registration()
            ->emailVerification()
            ->tenant(Organisation::class, slugAttribute: 'slug')
            ->tenantMiddleware([
                DefinirOrganisationCouranteFilament::class,
                AppliquerLaCharte::class,
            ], isPersistent: true)
            ->font((string) config('marque.police.nom'), Marque::police(), LocalFontProvider::class)
            ->colors(['primary' => Marque::palette(Marque::couleurEquipe())])
            ->brandLogo(fn (): ?string => Marque::logoDe(Filament::getTenant()) ?? Marque::logo())
            ->darkModeBrandLogo(fn (): ?string => Marque::logo(sombre: true))
            ->favicon(Marque::favicon())
            ->discoverResources(in: app_path('Filament/Equipe/Resources'), for: 'App\Filament\Equipe\Resources')
            ->discoverPages(in: app_path('Filament/Equipe/Pages'), for: 'App\Filament\Equipe\Pages')
            ->pages([
                MonEspace::class,
            ])
            ->brandName('Espace équipe')
            ->sidebarCollapsibleOnDesktop()
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
