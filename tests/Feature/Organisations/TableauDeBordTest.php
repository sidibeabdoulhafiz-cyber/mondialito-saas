<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Widgets\AFaire;
use App\Models\Equipe;
use App\Models\Organisation;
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
