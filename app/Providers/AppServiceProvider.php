<?php

namespace App\Providers;

use App\Enums\Fonction;
use App\Models\Organisation;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Push\EnvoiPush;
use App\Support\Push\EnvoiWebPush;
use App\Support\Ventes\Achats;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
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
        // Un compte dont l'adresse vient d'être confirmée retrouve ses achats faits sans compte.
        Event::listen(function (Verified $evenement): void {
            if ($evenement->user instanceof User) {
                Achats::rattacher($evenement->user);
            }
        });

        // Drapeaux de fonctionnalités (cahier des charges) : une fonction est ouverte à une organisation si son
        // forfait la comprend. Sans forfait attribué (organisations pilotes), tout est ouvert.
        foreach (Fonction::cases() as $fonction) {
            Feature::define($fonction->drapeau(), fn (Organisation $organisation): bool => $organisation->forfait?->inclut($fonction) ?? true);
        }
    }
}
