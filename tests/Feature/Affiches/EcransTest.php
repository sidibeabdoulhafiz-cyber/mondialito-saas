<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Affiches\Pages\ManageAffiches;
use App\Models\Affiche;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\Poules;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->organisation->forceFill(['forfait_id' => Forfait::query()->where('slug', 'pro-max')->value('id')])->save();
});

test('les écrans de l\'organisateur s\'ouvrent', function (string $page) {
    $this->actingAs($this->admin)->get('http://'.config('app.domaine').'/organisateur/toumodi/'.$page)->assertOk();
})->with(['affiches', 'partenaires', 'conceptions', 'abonnement', 'acces-et-visibilite']);

test('les écrans de la console s\'ouvrent', function (string $page) {
    $this->actingAs(User::factory()->superAdmin()->avecDoubleAuthentification()->create())->get('http://'.config('app.domaine').'/plateforme/'.$page)->assertOk();
})->with(['modeles-affiches', 'codes-promo', 'conceptions', 'reglages', 'forfaits']);

test('l\'affiche créée s\'ouvre aussitôt, avec ses téléchargements', function () {
    $tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        $equipes = Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        $equipes->each(fn (Equipe $equipe) => $equipe->forceFill(['poule_id' => $tournoi->poules()->value('id')])->save());

        return $tournoi;
    });

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageAffiches::class)
        ->mountAction('creer')->fillForm(['type' => 'poules'])
        ->assertFormFieldVisible('modele_affiche_id')->assertFormFieldHidden('photos')->assertFormFieldHidden('rencontre_id')
        ->fillForm(['tournoi_id' => $tournoi->id])->callMountedAction()
        ->assertMountedActionModalSee(['Story et statut WhatsApp', 'PDF A4']);
    expect(Affiche::query()->count())->toBe(1);
});
