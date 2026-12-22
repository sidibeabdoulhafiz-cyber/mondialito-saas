<?php

use App\Enums\StatutOrganisation;
use App\Models\Organisation;

function directiveCsp(string $politique, string $nom): string
{
    return collect(explode('; ', $politique))->first(fn (string $directive): bool => str_starts_with($directive, $nom.' '), '');
}

beforeEach(function () {
    Organisation::factory()->create(['statut' => StatutOrganisation::Active, 'slug' => 'toumodi', 'decor_noel' => 'oui']);
    $this->travelTo('2026-12-20 10:00');
});

test('les pages publiques n\'exécutent que nos scripts, tous porteurs du jeton de la réponse', function () {
    $reponse = $this->get('http://toumodi.localhost/')->assertOk();
    $scripts = directiveCsp($reponse->headers->get('Content-Security-Policy'), 'script-src');

    expect($scripts)->toMatch("/'nonce-[A-Za-z0-9]{20,}'/")->not->toContain('unsafe');
    preg_match("/'nonce-([^']+)'/", $scripts, $jeton);
    preg_match_all('/<script\b[^>]*>/', $reponse->getContent(), $balises);

    expect($balises[0])->not->toBeEmpty();
    foreach ($balises[0] as $balise) {
        expect($balise)->toContain('nonce="'.$jeton[1].'"');
    }
    expect($reponse->getContent())->not->toMatch('/\son(click|load|error|change|submit)=/i');
});

test('le jeton change à chaque réponse', function () {
    $jetons = collect([1, 2])->map(fn () => directiveCsp($this->get('http://toumodi.localhost/')->headers->get('Content-Security-Policy'), 'script-src'));

    expect($jetons[0])->not->toBe($jetons[1]);
});

test('les espaces de gestion évaluent du code (Livewire), sans script en ligne libre', function (string $chemin) {
    $politique = $this->get('http://localhost'.$chemin)->assertOk()->headers->get('Content-Security-Policy');

    expect(directiveCsp($politique, 'script-src'))->toContain("'unsafe-eval'")->not->toContain('unsafe-inline')
        ->and(directiveCsp($politique, 'object-src'))->toBe("object-src 'none'")
        ->and(directiveCsp($politique, 'frame-ancestors'))->toBe("frame-ancestors 'self'");
})->with(['/plateforme/login', '/organisateur/login', '/espace/login']);

test('le direct et les fichiers du domaine principal restent joignables', function () {
    config(['app.url' => 'https://exemple.ci', 'broadcasting.connections.reverb.options' => ['host' => 'direct.exemple.ci', 'port' => 443, 'useTLS' => true]]);
    $politique = $this->get('http://toumodi.localhost/')->headers->get('Content-Security-Policy');

    expect(directiveCsp($politique, 'connect-src'))->toContain('wss://direct.exemple.ci:443')
        ->and(directiveCsp($politique, 'img-src'))->toContain('https://exemple.ci');
});

test('un fichier n\'a pas de politique de contenu', function () {
    expect($this->get('http://toumodi.localhost/webmanifest-inconnu.json')->headers->has('X-Content-Type-Options'))->toBeTrue()
        ->and($this->getJson('http://toumodi.localhost/inconnu')->headers->has('Content-Security-Policy'))->toBeFalse();
});
