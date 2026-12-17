<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Resources\DemandesContact\Pages\ManageDemandesContact;
use App\Mail\MessageContact;
use App\Models\DemandeContact;
use App\Models\EmailJournal;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'email' => 'contact@toumodi.example']);
    $this->site = 'http://toumodi.'.config('app.domaine');
});

test('le visiteur écrit à l\'organisation, qui est prévenue ; il reçoit sa référence', function () {
    $this->get($this->site.'/contact')->assertOk()->assertSee('Contacter');

    $this->from($this->site.'/contact')->post($this->site.'/contact', ['nom' => 'Awa Koné', 'email' => 'awa@example.com', 'sujet' => 'Inscription de mon équipe', 'message' => 'Bonjour, comment inscrire une équipe U17 ?'])
        ->assertRedirect($this->site.'/contact')->assertSessionHas('succes');

    $demande = dansOrganisation($this->organisation, fn () => DemandeContact::query()->sole());
    expect($demande->reference)->toStartWith('C-')->and($demande->statut)->toBe('nouvelle');

    Mail::assertSent(MessageContact::class, fn (MessageContact $mail): bool => $mail->sorte === 'alerte' && $mail->hasTo('contact@toumodi.example'));
    Mail::assertSent(MessageContact::class, fn (MessageContact $mail): bool => $mail->sorte === 'accuse' && $mail->hasTo('awa@example.com'));
    expect(dansOrganisation($this->organisation, fn () => EmailJournal::query()->count()))->toBe(2);
});

test('un robot qui remplit le champ caché n\'enregistre rien ; un message trop court est refusé', function () {
    $this->post($this->site.'/contact', ['nom' => 'Robot', 'email' => 'r@example.com', 'sujet' => 'x', 'message' => 'Achetez maintenant !!!', 'site_web' => 'http://spam'])->assertRedirect();
    $this->post($this->site.'/contact', ['nom' => 'Awa', 'email' => 'awa@example.com', 'sujet' => 'x', 'message' => 'court'])->assertSessionHasErrors('message');

    expect(dansOrganisation($this->organisation, fn () => DemandeContact::query()->count()))->toBe(0);
});

test('le staff lit le message puis répond par e-mail', function () {
    $demande = dansOrganisation($this->organisation, fn () => DemandeContact::query()->create(['nom' => 'Awa', 'email' => 'awa@example.com', 'sujet' => 'Horaires', 'message' => 'À quelle heure est la finale ?']));
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(ManageDemandesContact::class)
        ->mountTableAction('lire', $demande);
    expect($demande->fresh()->statut)->toBe('en_cours');

    Livewire::test(ManageDemandesContact::class)
        ->callTableAction('repondre', $demande, ['texte' => 'La finale est à 16 h.'])
        ->assertNotified('Réponse envoyée à awa@example.com.');

    expect($demande->fresh()->statut)->toBe('en_attente');
    Mail::assertSent(MessageContact::class, fn (MessageContact $mail): bool => $mail->sorte === 'reponse' && $mail->reponse === 'La finale est à 16 h.' && $mail->hasTo('awa@example.com'));
});
