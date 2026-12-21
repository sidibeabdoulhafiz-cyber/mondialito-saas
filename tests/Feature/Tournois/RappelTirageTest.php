<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\PoulesDuTournoi;
use App\Mail\RappelTirage;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active]);
    $this->tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 8, 'tirage_at' => now()->addHours(20), 'tirage_lieu' => 'Mairie de Toumodi']);
        Equipe::factory()->inscrite()->count(3)->create(['tournoi_id' => $tournoi->id]);
        Equipe::factory()->create(['tournoi_id' => $tournoi->id, 'statut' => 'refusee']);

        return $tournoi;
    });
});

test('la veille du tirage, les présidents des équipes inscrites reçoivent le rappel, une seule fois', function () {
    $this->artisan('tirage:rappels')->expectsOutput('3 rappel(s) envoyé(s).')->assertSuccessful();

    Mail::assertSent(RappelTirage::class, 3);
    Mail::assertSent(RappelTirage::class, fn (RappelTirage $mail): bool => str_contains($mail->envelope()->subject, 'Rappel : tirage au sort demain')
        || str_contains($mail->envelope()->subject, 'aujourd’hui'));

    $this->artisan('tirage:rappels')->expectsOutput('0 rappel(s) envoyé(s).');
    Mail::assertSent(RappelTirage::class, 3);
});

test('l\'organisateur envoie le rappel à la main ; sans rappel automatique, rien ne part tout seul', function () {
    dansOrganisation($this->organisation, fn () => $this->tournoi->forceFill(['tirage_rappel_auto' => false])->saveQuietly());
    $this->artisan('tirage:rappels')->expectsOutput('0 rappel(s) envoyé(s).');

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(PoulesDuTournoi::class, ['record' => $this->tournoi->ulid])
        ->callAction('rappelTirage')
        ->assertNotified('Rappel envoyé à 3 président(s).');

    Mail::assertSent(RappelTirage::class, 3);
});
