<?php

use App\Enums\Fonction;
use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Rencontres\Pages\ListRencontres;
use App\Mail\ProgrammeEquipe;
use App\Models\EmailJournal;
use App\Models\Equipe;
use App\Models\Forfait;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Notifications;
use App\Support\Tournois\Poules;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'nom' => 'Mondialito de Toumodi', 'email' => 'contact@toumodi.test']);

    $this->tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);

        return $tournoi;
    });
});

function programmer(array $donnees = []): void
{
    Livewire::test(ListRencontres::class)->callAction('programmerEnMasse', [
        'tournoi' => test()->tournoi->id, 'du' => '2027-01-02', 'au' => '2027-01-31',
        'jours' => [6, 7], 'heures' => ['15:00', '17:00'], 'terrains' => ['Stade municipal'], 'unMatchParJour' => true, ...$donnees,
    ]);
}

test('après la programmation, chaque président reçoit le programme de son équipe, noté au journal', function () {
    Mail::fake();
    entrerDansLEspace($this->admin, $this->organisation);

    programmer();

    Mail::assertSent(ProgrammeEquipe::class, 4);
    Mail::assertSent(ProgrammeEquipe::class, function (ProgrammeEquipe $mail): bool {
        $html = $mail->render();

        return $mail->matchs->count() === 3 && str_contains($html, 'Stade municipal') && str_contains($html, 'L’équipe Mondialito de Toumodi')
            && $mail->hasReplyTo('contact@toumodi.test') && str_contains($mail->envelope()->subject, 'Programme de vos matchs');
    });

    expect(dansOrganisation($this->organisation, fn () => EmailJournal::query()->where('statut', 'envoye')->count()))->toBe(4);
});

test('sans la case, ou sans la fonction dans le forfait, rien ne part', function () {
    Mail::fake();
    entrerDansLEspace($this->admin, $this->organisation);

    programmer(['prevenir' => false]);
    Mail::assertNothingSent();

    $sansNotifications = Forfait::query()->create(['slug' => 'test', 'nom' => 'Test', 'fonctions' => [Fonction::PagePublique->value]]);
    $this->organisation->forceFill(['forfait_id' => $sansNotifications->id])->save();

    $resultat = dansOrganisation($this->organisation, fn () => Notifications::matchs($this->tournoi->rencontres()->get(), 'Programme'));
    expect($resultat)->toBe(['envoyes' => 0, 'echecs' => 0]);
    Mail::assertNothingSent();
});

test('un envoi qui échoue est noté au journal sans bloquer les autres', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Connexion SMTP refusée password=secret123'));

    $resultat = dansOrganisation($this->organisation, fn () => Notifications::matchs($this->tournoi->rencontres()->get(), 'Programme'));

    expect($resultat)->toBe(['envoyes' => 0, 'echecs' => 4]);
    $echec = dansOrganisation($this->organisation, fn () => EmailJournal::query()->where('statut', 'echec')->first());
    expect($echec->erreur)->toContain('Connexion SMTP refusée')->not->toContain('secret123');
});

test('depuis la liste, les matchs cochés partent aux présidents concernés', function () {
    Mail::fake();
    entrerDansLEspace($this->admin, $this->organisation);
    $premier = dansOrganisation($this->organisation, fn () => $this->tournoi->rencontres()->orderBy('id')->first());

    Livewire::test(ListRencontres::class)->callTableBulkAction('prevenir', [$premier])
        ->assertNotified('2 e-mail(s) envoyé(s) aux présidents.');

    Mail::assertSent(ProgrammeEquipe::class, 2);
});
