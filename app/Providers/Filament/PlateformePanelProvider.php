<?php

namespace App\Providers\Filament;

use App\Filament\Support\Habillage;
use App\Filament\Support\Rubrique;
use App\Http\Middleware\ExigerDoubleAuthentification;
use App\Support\Comptes\DoubleAuthentification;
use App\Support\Marque;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class PlateformePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return Habillage::poser($panel, [Rubrique::Organisateurs, Rubrique::Facturation, Rubrique::Affiches, Rubrique::Reglages])
            ->default()
            ->id('plateforme')
            ->path('plateforme')
            // Seulement sur le domaine principal : jamais sous l'adresse d'une organisation.
            ->domain(config('app.domaine'))
            ->login()
            ->profile()
            ->emailChangeVerification()
            // Le middleware dit pour qui elle est obligatoire.
            ->multiFactorAuthentication(DoubleAuthentification::application(), isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(ExigerDoubleAuthentification::class)
            ->brandName(Marque::nom())
            ->colors(['primary' => Marque::palette(Marque::couleur())])
            ->brandLogo(fn (): ?string => Marque::logo())
            ->darkModeBrandLogo(fn (): ?string => Marque::logo(sombre: true))
            ->favicon(Marque::favicon())
            ->discoverResources(in: app_path('Filament/Plateforme/Resources'), for: 'App\Filament\Plateforme\Resources')
            ->discoverPages(in: app_path('Filament/Plateforme/Pages'), for: 'App\Filament\Plateforme\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Plateforme/Widgets'), for: 'App\Filament\Plateforme\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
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
