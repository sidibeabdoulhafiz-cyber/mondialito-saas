<?php

namespace App\Providers;

use App\Enums\Fonction;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Exploitation\Demo;
use App\Support\OrganisationCourante;
use App\Support\Organisations\Roles;
use App\Support\Push\EnvoiPush;
use App\Support\Push\EnvoiWebPush;
use App\Support\Sms\EnvoiSms;
use App\Support\Sms\EnvoiSmsTest;
use App\Support\Ventes\Achats;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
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
        $this->app->scoped(Roles::class);
        $this->app->bind(EnvoiPush::class, EnvoiWebPush::class);
        // À remplacer selon config('sms.fournisseur') quand un prestataire sera choisi.
        $this->app->bind(EnvoiSms::class, EnvoiSmsTest::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Au téléphone, chaque ligne de tableau devient une fiche : ses boutons restent à l'écran.
        Table::configureUsing(fn (Table $table): Table => $table->stackedOnMobile());

        // Démonstration : aucun message ne sort, et chaque écran le rappelle.
        if (Demo::estActive()) {
            config(['mail.default' => 'log', 'sms.fournisseur' => 'test']);
            FilamentView::registerRenderHook(PanelsRenderHook::BODY_START, fn (): string => view('organisation.partials.demo')->render());
        }

        // Un compte dont l'adresse vient d'être confirmée retrouve ses achats faits sans compte.
        Event::listen(function (Verified $evenement): void {
            if ($evenement->user instanceof User) {
                Achats::rattacher($evenement->user);
            }
        });

        // Drapeaux de fonctionnalités (cahier des charges) : une fonction est ouverte à une organisation si son
        // forfait la comprend, sauf accès réglé à la main par la plateforme. Sans forfait (pilotes), tout est ouvert.
        foreach (Fonction::cases() as $fonction) {
            Feature::define($fonction->drapeau(), fn (Organisation $organisation): bool => $organisation->accesPrevu($fonction));
        }
    }
}
