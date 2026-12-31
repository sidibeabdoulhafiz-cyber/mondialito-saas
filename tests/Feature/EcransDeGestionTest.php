<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Rencontres\Pages\FeuilleDuMatch;
use App\Filament\Organisateur\Resources\Tournois\Pages\PoulesDuTournoi;
use App\Filament\Organisateur\Resources\Ventes\VenteResource;
use App\Filament\Plateforme\Resources\ModelesAffiche\ModeleAfficheResource;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Tournois\Resultats;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('les titres des espaces de gestion ne prennent une majuscule qu\'au premier mot', function () {
    expect(VenteResource::getTitleCasePluralModelLabel())->toBe('Registre des ventes')
        ->and(ModeleAfficheResource::getTitleCasePluralModelLabel())->toBe('Modèles d’affiches');

    foreach (['organisateur', 'plateforme', 'equipe'] as $espace) {
        foreach (Filament::getPanel($espace)->getResources() as $ressource) {
            /** @var class-string<resource> $ressource */
            expect($ressource::getTitleCasePluralModelLabel())->toBe(Str::ucfirst($ressource::getPluralModelLabel()));
        }
    }
});

test('la feuille de match affiche le score en grand et les poules un classement en tableau', function () {
    $admin = User::factory()->create();
    $organisation = Organisation::factory()->avecMembre($admin, RoleOrganisation::Administrateur)->create(['statut' => StatutOrganisation::Active]);

    [$tournoi, $match] = dansOrganisation($organisation, function () use ($admin): array {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4]);
        Equipe::factory()->inscrite()->count(3)->create(['tournoi_id' => $tournoi->id]);
        Equipe::factory()->inscrite()->create(['tournoi_id' => $tournoi->id, 'nom' => 'Étoile <b>du</b> Nord']);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->changerStatut(StatutTournoi::EnCours);
        $match = $tournoi->rencontres()->orderBy('numero')->first();
        Resultats::demarrer($match);

        return [$tournoi, $match->fresh()];
    });

    entrerDansLEspace($admin, $organisation);

    Livewire::test(FeuilleDuMatch::class, ['record' => $match->ulid])
        ->assertSeeHtml('class="ms-tableau"')
        ->assertSeeInOrder([$match->score(), 'En cours']);

    Livewire::test(PoulesDuTournoi::class, ['record' => $tournoi->ulid])
        ->assertSeeHtml('class="ms-classement"')
        ->assertSee('Étoile <b>du</b> Nord')
        ->assertDontSeeHtml('Étoile <b>du</b> Nord')
        ->assertSeeInOrder(['Départage : points', 'Équipe', 'Pts']);
});
