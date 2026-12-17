<?php

namespace App\Providers;

use App\Enums\Fonction;
use App\Models\Organisation;
use App\Support\OrganisationCourante;
use App\Support\Push\EnvoiPush;
use App\Support\Push\EnvoiWebPush;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(OrganisationCourante::class);
        $this->app->bind(EnvoiPush::class, EnvoiWebPush::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Drapeaux de fonctionnalités (cahier des charges) : une fonction est ouverte à une organisation si son
        // forfait la comprend. Sans forfait attribué (organisations pilotes), tout est ouvert.
        foreach (Fonction::cases() as $fonction) {
            Feature::define($fonction->drapeau(), fn (Organisation $organisation): bool => $organisation->forfait?->inclut($fonction) ?? true);
        }
    }
}
