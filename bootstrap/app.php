<?php

use App\Http\Middleware\AjouterEnTetesDeSecurite;
use App\Http\Middleware\ResoudreOrganisationParSousDomaine;
use App\Http\Middleware\ServirLeDomainePropre;
use App\Support\Exploitation\SuiviDesErreurs;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AjouterEnTetesDeSecurite::class);
        $middleware->append(ServirLeDomainePropre::class);

        // Le service worker renouvelle un abonnement aux alertes sans page ouverte, donc sans jeton.
        // Les notifications de paiement viennent du prestataire : elles sont signées.
        $middleware->validateCsrfTokens(except: ['alertes/renouveler', 'webhooks/saspay/*']);

        // L'organisation doit être connue avant de retrouver les modèles des routes, qui sont filtrés par elle.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResoudreOrganisationParSousDomaine::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Erreurs regroupées dans la console, avec une alerte à la première.
        $exceptions->report(fn (Throwable $erreur) => SuiviDesErreurs::noter($erreur));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
