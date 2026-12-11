<?php

use App\Http\Middleware\AjouterEnTetesDeSecurite;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;
use Database\Seeders\DatabaseSeeder;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Auth\Pages\Register;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('les espaces de gestion ne s\'ouvrent pas sous l\'adresse d\'une organisation', function (string $chemin) {
    Organisation::factory()->create(['slug' => 'toumodi']);

    $this->get('http://toumodi.localhost'.$chemin)->assertNotFound();
    $this->get('http://inconnu.localhost'.$chemin)->assertNotFound();
    $this->get('http://localhost'.$chemin)->assertOk();
})->with([
    'console plateforme' => '/plateforme/login',
    'espace organisateur' => '/organisateur/login',
]);

test('chaque réponse porte les en-têtes de sécurité', function (string $adresse) {
    Organisation::factory()->create(['slug' => 'toumodi']);

    $reponse = $this->get($adresse);

    foreach (AjouterEnTetesDeSecurite::EN_TETES as $nom => $valeur) {
        $reponse->assertHeader($nom, $valeur);
    }
    $reponse->assertHeaderMissing('Strict-Transport-Security');
})->with([
    'connexion à la plateforme' => 'http://localhost/plateforme/login',
    'espace public' => 'http://toumodi.localhost/',
]);

test('en HTTPS, le navigateur est invité à toujours utiliser HTTPS', function () {
    $this->get('https://localhost/plateforme/login')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

test('mettre un tournoi en avant ne touche pas aux tournois des autres organisations', function () {
    $courante = app(OrganisationCourante::class);
    $toumodi = Organisation::factory()->create();
    $bouake = Organisation::factory()->create();
    $tournoiDeBouake = $courante->pour($bouake, fn () => Tournoi::factory()->create(['mis_en_avant' => true]));
    $tournoiDeToumodi = $courante->pour($toumodi, fn () => Tournoi::factory()->create());

    $courante->sansFiltre(fn () => $tournoiDeToumodi->update(['mis_en_avant' => true]));

    expect($courante->sansFiltre(fn () => $tournoiDeBouake->fresh()->mis_en_avant))->toBeTrue();
});

test('les données de démonstration ne se chargent jamais en production', function () {
    app()->detectEnvironment(fn () => 'production');

    app(DatabaseSeeder::class)->run();
})->throws(RuntimeException::class, 'jamais en production');

test('un compte dont l\'adresse n\'est pas confirmée n\'entre pas dans l\'espace organisateur', function () {
    $user = User::factory()->unverified()->create();
    $organisation = Organisation::factory()->avecMembre($user)->create();

    $this->actingAs($user)
        ->get("http://localhost/organisateur/{$organisation->slug}")
        ->assertRedirectContains('/organisateur/email-verification');
});

test('une inscription envoie le lien de confirmation de l\'adresse', function () {
    Notification::fake();
    Filament::setCurrentPanel('organisateur');

    Livewire::test(Register::class)
        ->fillForm([
            'name' => 'Nouvel organisateur',
            'email' => 'nouveau@exemple.test',
            'password' => 'un-mot-de-passe-solide',
            'passwordConfirmation' => 'un-mot-de-passe-solide',
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $user = User::where('email', 'nouveau@exemple.test')->sole();
    expect($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
});
