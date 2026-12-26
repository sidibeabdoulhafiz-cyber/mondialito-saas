<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Widgets\AFaire;
use App\Filament\Organisateur\Widgets\Bienvenue;
use App\Filament\Organisateur\Widgets\ProchainsMatchs;
use App\Filament\Organisateur\Widgets\TournoisEnCours;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use Filament\Pages\Dashboard;
use Livewire\Livewire;

test('le tableau de bord compte ce qui attend l\'organisation, et rien d\'une autre organisation', function () {
    $admin = User::factory()->avecDoubleAuthentification()->create();
    $organisation = Organisation::factory()->avecMembre($admin, RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::Active]);
    $autre = Organisation::factory()->create(['statut' => StatutOrganisation::Active]);

    dansOrganisation($organisation, function (): void {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert]);
        Equipe::factory()->count(2)->create(['tournoi_id' => $tournoi->id]);
    });
    dansOrganisation($autre, function (): void {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert]);
        Equipe::factory()->count(5)->create(['tournoi_id' => $tournoi->id]);
    });

    entrerDansLEspace($admin, $organisation);

    $valeurs = collect((fn (): array => $this->getStats())->call(new AFaire))
        ->mapWithKeys(fn ($stat): array => [(string) $stat->getLabel() => $stat->getValue()]);

    expect($valeurs['Inscriptions à valider'])->toBe(2)
        ->and($valeurs['Matchs aujourd’hui'])->toBe(0);

    Livewire::test(AFaire::class)->assertSee('Équipes en attente');

    $this->get(Dashboard::getUrl(panel: 'organisateur', tenant: $organisation))->assertOk()->assertSee('Inscriptions à valider');
});

test('les matchs à venir et l\'avancement des tournois ne montrent que l\'organisation ouverte', function () {
    $admin = User::factory()->avecDoubleAuthentification()->create();
    $organisation = Organisation::factory()->avecMembre($admin, RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::Active]);
    $autre = Organisation::factory()->create(['statut' => StatutOrganisation::Active]);

    foreach ([[$organisation, 'Coupe du quartier'], [$autre, 'Coupe voisine']] as [$proprietaire, $nom]) {
        dansOrganisation($proprietaire, function () use ($nom): void {
            $tournoi = Tournoi::factory()->create(['nom' => $nom, 'statut' => StatutTournoi::EnCours]);
            Rencontre::factory()->create(['tournoi_id' => $tournoi->id, 'statut' => StatutRencontre::Planifie, 'date_heure' => now()->addDay()]);
            Rencontre::factory()->create(['tournoi_id' => $tournoi->id, 'statut' => StatutRencontre::Termine, 'score_domicile' => 1, 'score_exterieur' => 0]);
        });
    }

    entrerDansLEspace($admin, $organisation);

    Livewire::test(ProchainsMatchs::class)->assertSee('Coupe du quartier')->assertDontSee('Coupe voisine');
    Livewire::test(TournoisEnCours::class)->assertSee('Coupe du quartier')->assertSee('1 / 2 matchs joués')->assertDontSee('Coupe voisine');
    Livewire::test(Bienvenue::class)->assertSee('Créer un tournoi')->assertSee('Voir ma page publique');
});

test('le bandeau ne propose pas une page publique encore fermée', function () {
    $admin = User::factory()->avecDoubleAuthentification()->create();
    $organisation = Organisation::factory()->avecMembre($admin, RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::EnAttente]);
    entrerDansLEspace($admin, $organisation);

    Livewire::test(Bienvenue::class)->assertSee($organisation->nom)->assertDontSee('Voir ma page publique');
});
