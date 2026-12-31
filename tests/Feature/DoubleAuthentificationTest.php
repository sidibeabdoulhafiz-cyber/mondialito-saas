<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\EditTournoi;
use App\Filament\Plateforme\Resources\Comptes\Pages\ManageComptes;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Comptes\SuppressionCompte;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FAQRCode\Google2FA;

beforeEach(function () {
    $this->organisation = Organisation::factory()->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->espace = 'http://localhost/organisateur/toumodi';
    $this->tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert]));
});

test('propriétaire et administrateur activent la double authentification avant d\'entrer', function (RoleOrganisation $role) {
    $membre = User::factory()->create();
    $this->organisation->ajouterMembre($membre, $role);

    $this->actingAs($membre)->get($this->espace)->assertRedirectContains('/organisateur/multi-factor-authentication/set-up');
    $this->get('http://localhost/organisateur/multi-factor-authentication/set-up')->assertOk();

    $membre->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $this->get($this->espace)->assertOk();
})->with([RoleOrganisation::Proprietaire, RoleOrganisation::Administrateur]);

test('avant le premier tournoi ouvert, l\'organisateur découvre son espace sans code ; l\'ouverture le demande', function () {
    dansOrganisation($this->organisation, fn () => $this->tournoi->forceFill(['statut' => StatutTournoi::Brouillon])->saveQuietly());
    $membre = User::factory()->create();
    $this->organisation->ajouterMembre($membre, RoleOrganisation::Proprietaire);
    $this->actingAs($membre)->get($this->espace)->assertOk();

    entrerDansLEspace($membre, $this->organisation);
    Livewire::test(EditTournoi::class, ['record' => $this->tournoi->ulid])->callAction('ouvrir')
        ->assertRedirectContains('/multi-factor-authentication/set-up');
    expect($this->tournoi->fresh()->statut)->toBe(StatutTournoi::Brouillon);

    $membre->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    Livewire::test(EditTournoi::class, ['record' => $this->tournoi->ulid])->callAction('ouvrir')->assertNoRedirect();
    expect($this->tournoi->fresh()->statut)->toBe(StatutTournoi::Ouvert);
});

test('elle reste facultative pour un gestionnaire de match', function () {
    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);

    $this->actingAs($gestionnaire)->get($this->espace)->assertOk();
});

test('les documents de l\'organisation l\'exigent aussi', function () {
    $admin = User::factory()->create();
    $this->organisation->ajouterMembre($admin, RoleOrganisation::Administrateur);
    $piece = route('contact.piece', ['organisation' => $this->organisation, 'historique' => 1]);

    $this->actingAs($admin)->get($piece)->assertRedirectContains('/multi-factor-authentication/set-up');

    $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $this->get($piece)->assertNotFound();
});

test('la console plateforme l\'exige des super administrateurs', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->get('http://localhost/plateforme')
        ->assertRedirectContains('/plateforme/multi-factor-authentication/set-up');
    $this->actingAs(User::factory()->superAdmin()->avecDoubleAuthentification()->create())->get('http://localhost/plateforme')->assertOk();
});

test('une fois activée, le code est demandé à la connexion de chaque espace', function (string $panneau) {
    $membre = User::factory()->superAdmin()->avecDoubleAuthentification()->create();
    Filament::setCurrentPanel($panneau);

    $connexion = Livewire::test(Login::class)->fillForm(['email' => $membre->email, 'password' => 'password'])->call('authenticate');
    $this->assertGuest();

    $connexion->fillForm(['app' => ['code' => '000000']], 'multiFactorChallengeForm')->call('authenticate');
    $this->assertGuest();

    $connexion->fillForm(['app' => ['code' => app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')]], 'multiFactorChallengeForm')->call('authenticate');
    $this->assertAuthenticatedAs($membre);
})->with(['organisateur', 'plateforme', 'equipe']);

test('la clé et les codes de secours sont chiffrés en base et jamais exposés', function () {
    $membre = User::factory()->avecDoubleAuthentification()->create();
    $membre->saveAppAuthenticationRecoveryCodes(['code-de-secours']);
    $ligne = DB::table('users')->find($membre->id);

    expect($ligne->app_authentication_secret)->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($ligne->app_authentication_recovery_codes)->not->toContain('code-de-secours')
        ->and($membre->fresh()->toArray())->not->toHaveKeys(['app_authentication_secret', 'app_authentication_recovery_codes']);
});

test('la plateforme la réinitialise pour un compte, et l\'anonymisation efface la clé', function () {
    $superAdmin = User::factory()->superAdmin()->avecDoubleAuthentification()->create();
    $membre = User::factory()->avecDoubleAuthentification()->create();
    $this->actingAs($superAdmin);
    Filament::setCurrentPanel('plateforme');

    Livewire::test(ManageComptes::class)
        ->assertTableActionHidden('reinitialiserDoubleAuthentification', $superAdmin)
        ->callTableAction('reinitialiserDoubleAuthentification', $membre)
        ->assertNotified('Double authentification réinitialisée.');
    expect($membre->fresh()->getAppAuthenticationSecret())->toBeNull();

    $membre->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    DB::table('clubs')->insert(['nom' => 'Lions', 'slug' => 'lions', 'cle' => 'lions', 'president_id' => $membre->id, 'created_at' => now(), 'updated_at' => now()]);
    expect(SuppressionCompte::supprimer($membre->fresh(), $superAdmin))->toBe('anonymise')
        ->and($membre->fresh()->getAppAuthenticationSecret())->toBeNull();
});
