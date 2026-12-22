<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Filament\Organisateur\Tenancy\ProfilOrganisation;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Marque;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Logo PNG : un fond blanc et un grand carré de la couleur donnée.
 */
function logoDeCouleur(int $r, int $g, int $b): string
{
    $image = imagecreatetruecolor(100, 100);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    imagefilledrectangle($image, 20, 20, 80, 80, imagecolorallocate($image, $r, $g, $b));
    imagefilledrectangle($image, 40, 40, 45, 45, imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

test('sans couleur propre, l\'organisation prend celle du SaaS, réglée dans la configuration', function () {
    config(['marque.couleurs.principale' => '#123abc']);

    expect(Marque::couleur())->toBe('#123ABC')
        ->and(Marque::couleur(Organisation::factory()->make()))->toBe('#123ABC')
        ->and(Marque::couleur(Organisation::factory()->make(['couleur' => 'rouge'])))->toBe('#123ABC')
        ->and(Marque::logo())->toBeNull();
});

test('le logo de l\'organisation donne sa couleur à son espace', function () {
    Storage::fake('public');
    Storage::disk('public')->put('logos/vert.png', logoDeCouleur(22, 163, 74));
    $organisation = Organisation::factory()->create(['statut' => StatutOrganisation::Active]);

    $organisation->definirLogo('logos/vert.png');

    $couleur = $organisation->fresh()->couleur;
    $ecarts = array_map(fn (int $obtenu, int $attendu): int => abs($obtenu - $attendu), sscanf($couleur, '#%02x%02x%02x'), [22, 163, 74]);

    expect(max($ecarts))->toBeLessThanOrEqual(2)
        ->and(Marque::couleur($organisation))->toBe($couleur)
        ->and(Marque::logoDe($organisation))->toContain('logos/vert.png');

    $organisation->definirLogo(null);
    expect($organisation->fresh()->couleur)->toBeNull();
});

test('un logo sans couleur franche ne donne pas de couleur', function () {
    $fichier = tempnam(sys_get_temp_dir(), 'logo');
    file_put_contents($fichier, logoDeCouleur(120, 120, 120));

    expect(Marque::couleurDominante($fichier))->toBeNull();
});

test('dans l\'espace organisateur, les écrans prennent la couleur de l\'organisation', function () {
    $admin = User::factory()->avecDoubleAuthentification()->create();
    $organisation = Organisation::factory()->avecMembre($admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'couleur' => '#16A34A']);

    $this->actingAs($admin)->get('http://'.config('app.domaine').'/organisateur/'.$organisation->slug)->assertOk();

    expect(FilamentColor::getColor('primary'))->toBe(Marque::palette('#16A34A'));
});

test('l\'administrateur envoie son logo depuis le profil : la couleur en est tirée, et il peut la corriger', function () {
    Storage::fake('public');
    $admin = User::factory()->create();
    $organisation = Organisation::factory()->avecMembre($admin, RoleOrganisation::Administrateur)
        ->create(['statut' => StatutOrganisation::Active, 'telephone' => null]);
    entrerDansLEspace($admin, $organisation);

    Livewire::test(ProfilOrganisation::class)
        ->fillForm(['logo' => UploadedFile::fake()->createWithContent('logo.png', logoDeCouleur(37, 99, 235)), 'couleur' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($organisation->fresh()->couleur)->toStartWith('#2')
        ->and($organisation->fresh()->logo)->toStartWith('organisations/logos/');

    Livewire::test(ProfilOrganisation::class)
        ->fillForm(['couleur' => '#aa0000'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($organisation->fresh()->couleur)->toBe('#AA0000');
});
