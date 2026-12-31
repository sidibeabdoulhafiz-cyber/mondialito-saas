<?php

namespace App\Providers\Filament;

use App\Filament\Organisateur\Tenancy\CreerOrganisation;
use App\Filament\Organisateur\Tenancy\ProfilOrganisation;
use App\Filament\Support\Habillage;
use App\Filament\Support\Rubrique;
use App\Http\Middleware\AppliquerLaCharte;
use App\Http\Middleware\DefinirOrganisationCouranteFilament;
use App\Http\Middleware\ExigerDoubleAuthentification;
use App\Models\Organisation;
use App\Support\Comptes\DoubleAuthentification;
use App\Support\Marque;
use App\Support\Organisations\Assistance;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class OrganisateurPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return Habillage::poser($panel, [Rubrique::Tournois, Rubrique::Equipes, Rubrique::Ventes, Rubrique::PagePublique, Rubrique::Reglages])
            ->id('organisateur')
            ->path('organisateur')
            // Seulement sur le domaine principal : jamais sous l'adresse d'une organisation.
            ->domain(config('app.domaine'))
            ->login()
            ->passwordReset()
            ->profile()
            ->emailChangeVerification()
            // Le middleware dit pour qui elle est obligatoire.
            ->multiFactorAuthentication(DoubleAuthentification::application(), isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(ExigerDoubleAuthentification::class)
            ->registration()
            ->emailVerification()
            ->tenant(Organisation::class, slugAttribute: 'slug')
            ->tenantRegistration(CreerOrganisation::class)
            ->tenantProfile(ProfilOrganisation::class)
            ->renderHook(PanelsRenderHook::BODY_START, fn (): ?View => ($aidee = Assistance::organisation(Filament::auth()->user()))
                ? view('filament.assistance', ['organisation' => $aidee, 'jusqua' => Assistance::jusqua()]) : null)
            ->tenantMiddleware([
                DefinirOrganisationCouranteFilament::class,
                AppliquerLaCharte::class,
            ], isPersistent: true)
            ->brandName(Marque::nom())
            ->colors(['primary' => Marque::palette(Marque::couleur())])
            ->brandLogo(fn (): ?string => Marque::logoDe(Filament::getTenant()) ?? Marque::logo())
            ->darkModeBrandLogo(fn (): ?string => Marque::logo(sombre: true))
            ->favicon(Marque::favicon())
            ->discoverResources(in: app_path('Filament/Organisateur/Resources'), for: 'App\Filament\Organisateur\Resources')
            ->discoverPages(in: app_path('Filament/Organisateur/Pages'), for: 'App\Filament\Organisateur\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Organisateur/Widgets'), for: 'App\Filament\Organisateur\Widgets')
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
