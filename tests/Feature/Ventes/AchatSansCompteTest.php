<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutPaiement;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Affilies\Pages\ManageAffilies;
use App\Filament\Organisateur\Resources\CodesVente\Pages\ManageCodesVente;
use App\Mail\BilletsEmis;
use App\Mail\MessagePlateforme;
use App\Models\Affilie;
use App\Models\CodeVente;
use App\Models\CommandeBillet;
use App\Models\CompteEncaissement;
use App\Models\Ecriture;
use App\Models\GainAffilie;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\SmsJournal;
use App\Models\Tournoi;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoteParticipation;
use App\Support\Paiements\Paiements;
use App\Support\Ventes\Affiliation;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Proprietaire)->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->site = 'http://toumodi.'.config('app.domaine');
    $this->offre = dansOrganisation($this->organisation, fn () => OffreBillet::query()->create([
        'tournoi_id' => Tournoi::factory()->create(['statut' => StatutTournoi::EnCours])->id, 'libelle' => 'Tribune', 'prix' => 2000, 'quota' => 5]));
    $this->acheter = fn (array $donnees = [], array $cookies = []) => $this->withCookies($cookies)->post($this->site.'/billets/'.$this->offre->ulid,
        ['nom' => 'Awa Koné', 'email' => 'Awa@Exemple.test', 'telephone' => '07 00 00 00 01', 'quantite' => 1, ...$donnees]);
    $this->derniere = fn (): CommandeBillet => dansOrganisation($this->organisation, fn () => CommandeBillet::query()->latest('id')->firstOrFail());
    $this->payer = function (CommandeBillet $commande): void {
        $this->get($this->site.'/achats/'.$commande->cle.'/payer')->assertRedirect();
        $this->post($this->site.'/achats/'.$commande->cle.'/simuler', ['reussi' => 1])->assertRedirect();
    };
});

test('on achète ses billets avec un nom, un e-mail et un téléphone, sans compte', function () {
    $this->get($this->site.'/billets/'.$this->offre->ulid)->assertOk()->assertSee('sans créer de compte');
    ($this->acheter)(['quantite' => 2, 'titulaires' => [1 => 'Yao Kouassi']])->assertRedirect();
    $commande = ($this->derniere)();
    expect($commande)->user_id->toBeNull()->client_email->toBe('awa@exemple.test')->montant->toBe(4000)->titulaires->toBe(['Awa Koné', 'Yao Kouassi']);
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo('awa@exemple.test') && str_contains($mail->lien, $commande->cle));

    $suivi = $this->site.'/achats/'.$commande->cle;
    $this->get($suivi)->assertOk()->assertSee('4 000 F CFA')->assertSee('Payer maintenant')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'same-origin');
    $this->get($suivi.'/billets')->assertOk()->assertSee('Aucun billet valide');
    $this->get($suivi.'/payer')->assertRedirectContains($commande->cle);
    // Revenir sur la page ne valide rien ; un échec se réessaie.
    $this->get($suivi)->assertSee('Simuler un paiement réussi');
    $this->post($suivi.'/simuler', ['reussi' => 0])->assertRedirect();
    expect(($this->derniere)()->statut)->toBe('en_attente');
    ($this->payer)($commande);

    expect(($this->derniere)()->statut)->toBe('payee');
    dansOrganisation($this->organisation, fn () => expect(SmsJournal::query()->pluck('objet')->all())->toBe(['billets']));
    $this->get($suivi)->assertSee('Vos billets sont prêts')->assertSee('Yao Kouassi');
    $this->get($suivi.'/billets')->assertOk()->assertSee('data:image/png;base64', false);
    Mail::assertSent(BilletsEmis::class, fn (BilletsEmis $mail): bool => $mail->hasTo('awa@exemple.test') && str_contains($mail->content()->with['lien'], $commande->cle.'/billets'));
});

test('le lien secret est la seule entrée, et seulement chez son organisation', function () {
    ($this->acheter)();
    $commande = ($this->derniere)();
    Organisation::factory()->create(['statut' => StatutOrganisation::Active, 'slug' => 'bouake']);

    $this->get($this->site.'/achats/'.str_repeat('x', 40))->assertNotFound();
    $this->get('http://bouake.'.config('app.domaine').'/achats/'.$commande->cle)->assertNotFound();
    // Un compte connecté ne peut pas payer ni annuler l'achat d'un autre depuis son espace.
    expect(fn () => dansOrganisation($this->organisation, fn () => Paiements::annulerParClient($commande->paiements()->sole(), $this->admin)))->toThrow(HttpException::class);

    $this->post($this->site.'/achats/'.$commande->cle.'/annuler')->assertRedirect();
    expect(($this->derniere)()->statut)->toBe('annulee');
});

test('des coordonnées fausses, un robot ou trop de commandes sont refusés', function () {
    ($this->acheter)(['email' => 'non', 'telephone' => 'abc'])->assertSessionHasErrors(['email', 'telephone']);
    ($this->acheter)(['site_web' => 'http://spam.test'])->assertStatus(422);
    ($this->acheter)(['quantite' => 6])->assertSessionHasErrors('quantite');
    foreach (range(1, 3) as $i) {
        ($this->acheter)()->assertSessionHasNoErrors();
    }
    ($this->acheter)()->assertSessionHasErrors('quantite');

    // Sans compte, les places se libèrent après deux heures.
    dansOrganisation($this->organisation, fn () => expect($this->offre->fresh()->placesRestantes())->toBe(2));
    $this->travel(3)->hours();
    dansOrganisation($this->organisation, fn () => expect($this->offre->fresh()->placesRestantes())->toBe(5));
});

test('le client sans compte envoie son reçu Wave', function () {
    dansOrganisation($this->organisation, fn () => (new CompteEncaissement)->forceFill(['moyen' => 'wave', 'wave_lien' => 'https://pay.wave.com/m/M_test/c/ci/'])->save());
    ($this->acheter)();
    $suivi = $this->site.'/achats/'.($this->derniere)()->cle;
    $this->get($suivi)->assertSee('https://pay.wave.com/m/M_test/c/ci/?amount=2000');
    $recu = fn (int $montant) => $this->post($suivi.'/recu', ['capture' => UploadedFile::fake()->image('recu.jpg', 400, 800), 'transaction' => 'T_ABC12345', 'montant' => $montant]);
    $recu(500)->assertSessionHasErrors('montant');
    $recu(2000)->assertSessionHasNoErrors();
    dansOrganisation($this->organisation, fn () => expect(Paiement::query()->sole()->statut)->toBe(StatutPaiement::EnVerification));
    $this->get($suivi)->assertSee('Reçu envoyé');
});

test('un compte retrouve ses achats quand son adresse est confirmée, pas avant', function () {
    ($this->acheter)();
    $compte = User::factory()->unverified()->create(['email' => 'awa@exemple.test']);
    expect(($this->derniere)()->user_id)->toBeNull();
    $compte->markEmailAsVerified();
    event(new Verified($compte));

    expect(($this->derniere)()->user_id)->toBe($compte->id);
    dansOrganisation($this->organisation, fn () => expect(Paiement::query()->sole()->user_id)->toBe($compte->id));
    ($this->payer)(($this->derniere)());
    expect(($this->derniere)()->statut)->toBe('payee');
});

test('un code de réduction baisse le prix, dans ses limites', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageCodesVente::class)->callAction('create', ['code' => 'finale', 'type' => 'pourcent', 'valeur' => 25, 'max_utilisations' => 1, 'est_actif' => true])->assertHasNoFormErrors();
    Livewire::test(ManageCodesVente::class)->callAction('create', ['code' => 'FINALE', 'type' => 'pourcent', 'valeur' => 5, 'est_actif' => true])->assertHasFormErrors(['code']);

    ($this->acheter)(['code' => 'inconnu'])->assertSessionHasErrors('code');
    ($this->acheter)(['code' => ' Finale '])->assertSessionHasNoErrors();
    expect(($this->derniere)())->montant->toBe(1500)->reduction->toBe(500);
    $this->get($this->site.'/achats/'.($this->derniere)()->cle)->assertSee('1 500 F CFA');
    ($this->acheter)(['code' => 'FINALE'])->assertSessionHasErrors('code');
});

test('la réduction ne laisse jamais un reste impayable en ligne', function (string $type, int $valeur, int $reduction) {
    expect((new CodeVente)->forceFill(['type' => $type, 'valeur' => $valeur])->reduction(2000))->toBe($reduction);
})->with([['pourcent', 95, 1800], ['pourcent', 100, 2000], ['montant', 5000, 2000], ['montant', 300, 300]]);

test('un affilié gagne sa part des ventes payées et son organisateur la lui verse', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ManageAffilies::class)->callAction('create', ['nom' => 'Koffi', 'taux' => 10, 'email' => 'koffi@exemple.test', 'est_actif' => true])->assertHasNoFormErrors();
    $affilie = Affilie::query()->sole();
    Mail::assertSent(MessagePlateforme::class, fn (MessagePlateforme $mail): bool => $mail->hasTo('koffi@exemple.test') && str_contains($mail->lien, $affilie->cle));

    $this->get($this->site.'/a/'.$affilie->code.'/'.$this->offre->ulid)->assertRedirect('/billets/'.$this->offre->ulid)->assertCookie(Affiliation::COOKIE, $affilie->code);
    $this->get($this->site.'/a/inconnu')->assertRedirect('/')->assertCookieMissing(Affiliation::COOKIE);
    ($this->acheter)(cookies: [Affiliation::COOKIE => $affilie->code]);
    $commande = ($this->derniere)();
    dansOrganisation($this->organisation, fn () => expect(GainAffilie::query()->exists())->toBeFalse());
    ($this->payer)($commande);
    dansOrganisation($this->organisation, fn () => expect(GainAffilie::query()->sole())->montant->toBe(200)->statut->toBe('a_verser'));
    $this->get($this->site.'/affiliation/'.$affilie->cle)->assertOk()->assertSee('200 F CFA')->assertDontSee('Awa');

    // Il ne gagne rien sur ses propres achats.
    ($this->acheter)(['email' => 'koffi@exemple.test'], [Affiliation::COOKIE => $affilie->code]);
    expect(($this->derniere)()->affilie_id)->toBeNull();

    entrerDansLEspace($this->admin, $this->organisation);
    expect(Affiliation::noterVerse($affilie, $this->admin, 150))->toBeFalse();
    Livewire::test(ManageAffilies::class)->callAction(TestAction::make('verser')->table($affilie))->assertNotified('Gains notés versés.');
    expect(GainAffilie::query()->sole()->statut)->toBe('verse');
});

test('le gain d\'une vente remboursée tombe', function () {
    $affilie = dansOrganisation($this->organisation, fn () => Affilie::query()->create(['nom' => 'Koffi', 'taux' => 10]));
    ($this->acheter)(cookies: [Affiliation::COOKIE => $affilie->code]);
    ($this->payer)(($this->derniere)());
    dansOrganisation($this->organisation, function (): void {
        Paiements::noterRemboursement(Paiement::query()->sole(), $this->admin);
        expect(GainAffilie::query()->sole()->statut)->toBe('annule')->and((int) Ecriture::query()->sum('net'))->toBe(0);
    });
});

test('on vote en payant sans compte ; un vote gratuit demande toujours un compte', function () {
    $creer = fn (string $type, int $prix): Vote => dansOrganisation($this->organisation, function () use ($type, $prix): Vote {
        $vote = Vote::query()->create(['titre' => 'Meilleur joueur '.$type, 'prix_voix' => $prix, 'max_voix_par_achat' => 10, 'est_publie' => true]);
        $vote->candidats()->create(['nom' => 'Aya']);

        return $vote;
    });
    $coordonnees = ['nom' => 'Awa Koné', 'email' => 'awa@exemple.test', 'telephone' => '0700000001', 'voix' => 3];
    $payant = $creer('payant', 200);
    $this->get($this->site.'/votes/'.$payant->slug)->assertOk()->assertSee('Voter sans créer de compte');
    $this->post($this->site.'/votes/'.$payant->slug, [...$coordonnees, 'candidat' => $payant->candidats()->withoutGlobalScopes()->value('id')])->assertRedirect();
    $participation = dansOrganisation($this->organisation, fn () => VoteParticipation::query()->sole());
    expect($participation)->user_id->toBeNull()->statut->toBe('en_attente');
    $this->get($this->site.'/achats/'.$participation->cle.'/payer')->assertRedirect();
    $this->post($this->site.'/achats/'.$participation->cle.'/simuler', ['reussi' => 1])->assertRedirect();
    expect(dansOrganisation($this->organisation, fn () => $participation->fresh()->statut))->toBe('comptee');

    $gratuit = $creer('gratuit', 0);
    $this->post($this->site.'/votes/'.$gratuit->slug, [...$coordonnees, 'candidat' => 1])->assertNotFound();
});
