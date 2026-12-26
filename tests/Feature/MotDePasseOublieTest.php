<?php

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword as NouveauMotDePasse;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

test('un mot de passe oublié se change par un lien reçu par e-mail', function (string $espace) {
    Notification::fake();
    $user = User::factory()->create();
    Filament::setCurrentPanel($espace);

    $this->get(Filament::getLoginUrl())->assertOk()->assertSee(Filament::getRequestPasswordResetUrl());
    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $user->email])->call('request')->assertHasNoFormErrors();
    Notification::assertSentTo($user, ResetPassword::class);

    Livewire::test(NouveauMotDePasse::class, ['email' => $user->email, 'token' => Password::createToken($user)])
        ->fillForm(['password' => 'un-nouveau-Mot-2027!', 'passwordConfirmation' => 'un-nouveau-Mot-2027!'])->call('resetPassword')->assertHasNoFormErrors();
    expect(Hash::check('un-nouveau-Mot-2027!', $user->fresh()->password))->toBeTrue();
})->with(['equipe', 'organisateur']);

test('une adresse inconnue ne reçoit rien', function () {
    Notification::fake();
    Filament::setCurrentPanel('equipe');
    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'inconnu@example.com'])->call('request');
    Notification::assertNothingSent();
});
