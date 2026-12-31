<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

test('les e-mails de compte sont en français', function () {
    $compte = User::factory()->unverified()->create();
    VerifyEmail::createUrlUsing(fn (): string => 'http://localhost/confirmer');
    ResetPassword::createUrlUsing(fn (): string => 'http://localhost/changer');
    $confirmation = (new VerifyEmail)->toMail($compte);
    $motDePasse = (new ResetPassword('jeton'))->toMail($compte);

    expect($confirmation->subject)->toBe('Confirmez votre adresse e-mail')
        ->and((string) $confirmation->render())->toContain('Bonjour,')->toContain('À bientôt,')->not->toContain('having trouble')->not->toContain('All rights')
        ->and($motDePasse->subject)->toBe('Changez votre mot de passe');

    VerifyEmail::$createUrlCallback = null;
    ResetPassword::$createUrlCallback = null;
});

test('chaque message de validation de Laravel a sa version française', function () {
    $cles = fn (string $langue): array => array_keys(Arr::dot(Arr::except(
        require $langue === 'fr' ? lang_path('fr/validation.php') : base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'), ['custom', 'attributes'])));

    expect(array_diff($cles('en'), $cles('fr')))->toBe([])
        ->and(Validator::make(['présentation' => 'court'], ['présentation' => 'min:20'])->errors()->first())->toBe('Le champ « présentation » doit avoir au moins 20 caractères.');
});

test('une page introuvable est en français et habillée', function () {
    $this->get('http://localhost/nulle-part')->assertNotFound()->assertSee('Page introuvable')->assertSee('Retour à l’accueil');
});
