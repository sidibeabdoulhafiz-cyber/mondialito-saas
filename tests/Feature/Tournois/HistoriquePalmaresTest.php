<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Tournois\EditionsPassees;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');

    dansOrganisation($this->organisation, function (): void {
        $this->actingAs($this->admin);

        foreach ([2024 => 'Lions', 2025 => 'Lions'] as $annee => $vainqueur) {
            $edition = EditionsPassees::creer(['nom' => 'Mondialito '.$annee, 'date_debut' => $annee.'-05-01']);
            EditionsPassees::importer($edition, "[Poule A]\nLions 2-1 Aigles | 12/05/{$annee}\n[Finale]\n{$vainqueur} 3-0 Aigles | 20/05/{$annee}");
            EditionsPassees::publier($edition, $this->admin, 'inconnu');
        }

        EditionsPassees::creer(['nom' => 'Brouillon 2026', 'date_debut' => '2026-05-01']);
    });
});

test('l\'historique montre chaque édition terminée avec son champion et ses chiffres', function () {
    $this->get($this->site.'/historique')->assertOk()
        ->assertSeeInOrder(['Mondialito 2025', 'Champion : Lions', 'Matchs : 2 · Buts : 6', 'Mondialito 2024'])
        ->assertDontSee('Brouillon 2026');
    $this->get($this->site)->assertSee('href="/palmares"', false);
});

test('le palmarès liste les distinctions validées, les équipes titrées, et se filtre', function () {
    $this->get($this->site.'/palmares')->assertOk()->assertSee('Lions : 2 titres')->assertSee('Finaliste');
    $this->get($this->site.'/palmares?q=aigles')->assertOk()->assertSee('Aigles')->assertDontSee('Équipes les plus titrées');
    $this->get($this->site.'/palmares?q=zzz')->assertOk()->assertSee('Aucun résultat pour cette recherche.');
});

test('sans la fonction dans le forfait, ni historique ni palmarès', function () {
    $forfait = Forfait::query()->create(['slug' => 'base', 'nom' => 'Base', 'fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $forfait->id])->save();

    $this->get($this->site.'/historique')->assertNotFound();
    $this->get($this->site.'/palmares')->assertNotFound();
});
