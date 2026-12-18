<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Tournois\Pages\PoulesDuTournoi;
use App\Mail\CalendrierPoules;
use App\Models\Equipe;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Tournois\MatchsDePoule;
use App\Support\Tournois\Poules;
use App\Support\Visuels\AfficheCalendrier;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');
    $this->tournoi = dansOrganisation($this->organisation, function (): Tournoi {
        $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert, 'max_equipes' => 4, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2]);
        Equipe::factory()->inscrite()->count(4)->create(['tournoi_id' => $tournoi->id]);
        Poules::creer($tournoi, 1);
        Poules::tirer($tournoi, $this->admin);
        MatchsDePoule::generer($tournoi);
        $tournoi->rencontres()->update(['est_publie' => true]);

        return $tournoi->fresh();
    });
});

test('le calendrier des poules se télécharge en image et en PDF ; un tournoi en brouillon n\'en a pas', function () {
    $image = $this->get($this->site.'/tournois/'.$this->tournoi->slug.'/calendrier-poules.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    [$largeur, $hauteur] = getimagesizefromstring(file_get_contents($image->baseResponse->getFile()->getPathname()));
    expect([$largeur, $hauteur])->toBe([AfficheCalendrier::L, AfficheCalendrier::H]);

    $pdf = $this->get($this->site.'/tournois/'.$this->tournoi->slug.'/calendrier-poules.pdf?telecharger=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF-1.4')->and($pdf->headers->get('Content-Disposition'))->toContain('attachment');
    $this->get($this->site.'/tournois/'.$this->tournoi->slug)->assertSee('calendrier-poules.pdf');

    dansOrganisation($this->organisation, fn () => $this->tournoi->forceFill(['statut' => StatutTournoi::Brouillon])->saveQuietly());
    $this->get($this->site.'/tournois/'.$this->tournoi->slug.'/calendrier-poules.jpg')->assertNotFound();
});

test('l\'organisateur envoie le calendrier aux présidents, PDF joint', function () {
    Mail::fake();
    entrerDansLEspace($this->admin, $this->organisation);

    Livewire::test(PoulesDuTournoi::class, ['record' => $this->tournoi->ulid])
        ->callAction('calendrier')
        ->assertNotified('4 e-mail(s) envoyé(s) aux présidents.');

    Mail::assertSent(CalendrierPoules::class, 4);
    Mail::assertSent(CalendrierPoules::class, fn (CalendrierPoules $mail): bool => count($mail->attachments()) === 2);
});
