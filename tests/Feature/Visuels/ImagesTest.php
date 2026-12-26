<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Resources\Equipes\Pages\CreateEquipe;
use App\Filament\Organisateur\Resources\Equipes\EquipeResource;
use App\Filament\Organisateur\Resources\OffresBillets\Pages\CreateOffreBillet;
use App\Models\Equipe;
use App\Models\OffreBillet;
use App\Models\Organisation;
use App\Models\Tournoi;
use App\Models\User;
use App\Models\Vote;
use App\Support\Exploitation\EssaiDePaiement;
use App\Support\Images;
use App\Support\Visuels\VisuelPartage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->avecDoubleAuthentification()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi']);
    $this->tournoi = dansOrganisation($this->organisation, fn () => Tournoi::factory()->create(['statut' => StatutTournoi::Ouvert]));
    $this->image = fn (string $dossier = 'essai'): string => Images::enregistrer(UploadedFile::fake()->image('photo.jpg', 900, 600), $dossier, 600);
});

test('une image envoyée est réduite et réenregistrée, un faux fichier est refusé', function () {
    $chemin = Images::enregistrer(UploadedFile::fake()->image('photo.png', 3000, 1500), 'votes', 1600);

    expect($chemin)->toStartWith('votes/')
        ->and(array_slice(getimagesize(Storage::disk('public')->path($chemin)), 0, 2))->toBe([1600, 800])
        ->and(fn () => Images::enregistrer(UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;'), 'votes', 1600))->toThrow(ValidationException::class);
});

test('un logo garde son fond transparent', function () {
    $image = imagecreatetruecolor(200, 200);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    ob_start();
    imagepng($image);

    $chemin = Images::enregistrer(UploadedFile::fake()->createWithContent('logo.png', (string) ob_get_clean()), 'logos', 600);

    expect($chemin)->toEndWith('.png')
        ->and(imagecolorat(imagecreatefrompng(Storage::disk('public')->path($chemin)), 10, 10) >> 24 & 0x7F)->toBe(127);
});

test('l’ancien fichier est effacé quand l’image change ou que l’élément est supprimé', function () {
    dansOrganisation($this->organisation, function () {
        [$ancienne, $nouvelle, $photo] = [($this->image)(), ($this->image)(), ($this->image)()];
        $vote = Vote::query()->create(['titre' => 'Meilleur joueur', 'image' => $ancienne]);
        $vote->candidats()->create(['nom' => 'Awa Koné', 'photo' => $photo]);

        $vote->update(['image' => $nouvelle]);
        Storage::disk('public')->assertMissing($ancienne)->assertExists($nouvelle);

        $vote->delete();
        Storage::disk('public')->assertMissing([$nouvelle, $photo]);
    });
});

test('l’organisation ajoute l’image d’une offre, visible par le public', function () {
    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(CreateOffreBillet::class)
        ->fillForm(['tournoi_id' => $this->tournoi->id, 'libelle' => 'Tribune', 'prix' => 0, 'image' => UploadedFile::fake()->image('affiche.jpg', 800, 450)])
        ->call('create')->assertHasNoFormErrors();
    $offre = dansOrganisation($this->organisation, fn () => OffreBillet::query()->firstOrFail());

    expect($offre->image)->toStartWith('billetterie/');
    Storage::disk('public')->assertExists($offre->image);
    $this->get('http://toumodi.'.config('app.domaine').'/billets/'.$offre->ulid)->assertOk()->assertSee($offre->image);
});

test('le logo du président apparaît sur la page du tournoi, et l’organisation les télécharge', function () {
    $president = User::factory()->create();
    $this->organisation->ajouterMembre($president, RoleOrganisation::PresidentEquipe);
    entrerDansLEspaceEquipe($president, $this->organisation);
    Livewire::test(CreateEquipe::class)
        ->fillForm(['tournoi_id' => $this->tournoi->id, 'nom' => 'Lions', 'telephone' => '0700000000', 'reglement' => true, 'logo' => UploadedFile::fake()->image('logo.png', 300, 300)])
        ->call('create')->assertHasNoFormErrors();

    dansOrganisation($this->organisation, function () {
        $lions = Equipe::query()->where('nom', 'Lions')->firstOrFail();
        $lions->forceFill(['statut' => 'inscrite'])->save();
        $autre = Equipe::factory()->inscrite()->create(['tournoi_id' => $this->tournoi->id, 'logo' => ($this->image)()]);

        $this->get('http://toumodi.'.config('app.domaine').'/tournois/'.$this->tournoi->slug)->assertOk()->assertSee($lions->logo);
        expect(EquipeResource::telechargerLogos(collect([$lions, $autre]))->headers->get('content-disposition'))->toContain('.zip')
            ->and(EquipeResource::telechargerLogos(collect([$lions]))->headers->get('content-disposition'))->toContain('logo-lions');
    });
});

test('le visuel de partage est refait quand le logo d’une équipe change', function () {
    dansOrganisation($this->organisation, function () {
        [$une, $deux] = Equipe::factory()->inscrite()->count(2)->create(['tournoi_id' => $this->tournoi->id])->all();
        $rencontre = $this->tournoi->rencontres()->make();
        $rencontre->forceFill(['numero' => 'M1', 'equipe_domicile_id' => $une->id, 'equipe_exterieur_id' => $deux->id])->save();
        $avant = VisuelPartage::match($rencontre->fresh());
        $une->update(['logo' => ($this->image)()]);

        expect(VisuelPartage::match($rencontre->fresh()))->not->toBe($avant);
    });
});

test('le paiement de test d’une mise en ligne aboutit et ne laisse aucune trace', function () {
    Mail::fake();
    config(['paiements.test' => true]);
    $avant = Organisation::query()->count();

    EssaiDePaiement::faire();

    expect(Organisation::query()->count())->toBe($avant)
        ->and(DB::table('paiements')->count())->toBe(0)->and(DB::table('ecritures')->count())->toBe(0);
});
