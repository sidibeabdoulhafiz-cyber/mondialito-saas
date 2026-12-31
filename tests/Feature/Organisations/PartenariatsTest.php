<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutOrganisation;
use App\Enums\TypeAvantage;
use App\Filament\Organisateur\Pages\AvantagesEtParrainage;
use App\Filament\Organisateur\Tenancy\CreerOrganisation;
use App\Filament\Plateforme\Resources\OffresPartenaires\Pages\ManageOffresPartenaires;
use App\Models\Avantage;
use App\Models\CodePromo;
use App\Models\Forfait;
use App\Models\OffrePartenaire;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Partenariats;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->gratuit = Forfait::query()->where('slug', 'gratuit')->sole();
    $this->pro = Forfait::query()->where('slug', 'pro')->sole();
    $this->proprietaire = User::factory()->create();
    $this->organisation = Organisation::factory()->avecMembre($this->proprietaire, RoleOrganisation::Proprietaire)
        ->create(['statut' => StatutOrganisation::Active, 'nom' => 'Ligue de Bouaké', 'forfait_id' => $this->gratuit->id]);
});

test('la plateforme ajoute l’offre d’un partenaire, et l’organisateur en profite une seule fois', function () {
    $this->actingAs(User::factory()->superAdmin()->create());
    Filament::setCurrentPanel('plateforme');
    Livewire::test(ManageOffresPartenaires::class)
        ->callAction('create', ['partenaire' => 'Maillots Express', 'titre' => '10 % sur les maillots', 'code' => 'FOOT10', 'lien' => 'https://exemple.test/maillots', 'est_active' => true])
        ->assertHasNoFormErrors();
    $offre = OffrePartenaire::query()->sole();

    entrerDansLEspace($this->proprietaire, $this->organisation);
    // Le code ne se montre qu'une fois l'offre prise.
    Livewire::test(AvantagesEtParrainage::class)->assertSee('Maillots Express')->assertDontSee('FOOT10')
        ->callAction(TestAction::make('profiter'.$offre->id)->schemaComponent('partenaires.offre-'.$offre->id, schema: 'content'));
    Livewire::test(AvantagesEtParrainage::class)->assertSee('FOOT10')->assertSee('https://exemple.test/maillots');

    Partenariats::profiter($this->organisation, $this->proprietaire, $offre->id);
    expect($offre->organisations()->count())->toBe(1);

    Filament::setCurrentPanel('plateforme');
    $this->actingAs(User::factory()->superAdmin()->create());
    Livewire::test(ManageOffresPartenaires::class)->assertTableColumnStateSet('organisations_count', 1, $offre);
});

test('une offre se limite à des forfaits et à des dates', function () {
    $reservee = OffrePartenaire::query()->create(['partenaire' => 'A', 'titre' => 'Pour Pro', 'forfaits' => [(string) $this->pro->id]]);
    OffrePartenaire::query()->create(['partenaire' => 'B', 'titre' => 'Finie', 'fin' => today()->subDay()]);
    OffrePartenaire::query()->create(['partenaire' => 'C', 'titre' => 'Plus tard', 'debut' => today()->addDay()]);
    OffrePartenaire::query()->create(['partenaire' => 'D', 'titre' => 'Fermée', 'est_active' => false]);
    OffrePartenaire::query()->create(['partenaire' => 'E', 'titre' => 'Dernier jour', 'fin' => today()]);
    $visibles = fn (): array => OffrePartenaire::query()->enCours()->pour($this->organisation)->pluck('titre')->all();

    expect($visibles())->toBe(['Dernier jour'])
        ->and(fn () => Partenariats::profiter($this->organisation, $this->proprietaire, $reservee->id))->toThrow('n’est plus disponible');

    $this->organisation->forceFill(['forfait_id' => $this->pro->id])->save();
    expect($visibles())->toBe(['Pour Pro', 'Dernier jour']);
});

test('un membre qui ne gère pas l’abonnement ne prend pas d’offre', function () {
    $offre = OffrePartenaire::query()->create(['partenaire' => 'A', 'titre' => 'Offre']);
    $this->organisation->ajouterMembre($controleur = User::factory()->create(), RoleOrganisation::Controleur);

    expect(fn () => Partenariats::profiter($this->organisation, $controleur, $offre->id))->toThrow(HttpException::class);
    entrerDansLEspace($controleur, $this->organisation);
    expect(AvantagesEtParrainage::canAccess())->toBeFalse();
});

test('une promotion annoncée s’utilise d’un geste, un code privé reste caché', function () {
    $annonce = CodePromo::query()->create(['code' => 'RENTREE', 'titre' => 'Offre de rentrée', 'type' => TypeAvantage::Conceptions, 'valeur' => 2, 'est_actif' => true, 'est_public' => true]);
    CodePromo::query()->create(['code' => 'SECRET', 'titre' => 'Offre privée', 'type' => TypeAvantage::Conceptions, 'valeur' => 2, 'est_actif' => true]);

    entrerDansLEspace($this->proprietaire, $this->organisation);
    Livewire::test(AvantagesEtParrainage::class)->assertSee('Offre de rentrée')->assertSee('2 conceptions d’affiche offertes')->assertDontSee('Offre privée')
        ->callAction(TestAction::make('utiliser'.$annonce->id)->schemaComponent('promotions.promotion-'.$annonce->id, schema: 'content'));

    expect(Avantage::query()->sole()->libelle)->toBe('Code RENTREE');
    Livewire::test(AvantagesEtParrainage::class)->assertDontSee('Offre de rentrée')->assertSee('Code RENTREE');
});

test('un code de parrainage ou un code promo se saisit à la création de l’organisation', function () {
    CodePromo::query()->create(['code' => 'LIGUE25', 'type' => TypeAvantage::Conceptions, 'valeur' => 1, 'est_actif' => true]);
    $creer = function (string $slug, string $code) {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('organisateur');

        return Livewire::test(CreerOrganisation::class)
            ->fillForm(['nom' => 'Coupe', 'slug' => $slug, 'ville' => 'Daloa', 'presentation' => 'Tournoi annuel de seize équipes à Daloa.', 'code' => $code])->call('register');
    };

    $creer('par-parrain', ' '.mb_strtoupper($this->organisation->code_parrainage).' ')->assertHasNoFormErrors();
    $creer('par-promo', 'ligue25')->assertHasNoFormErrors();
    $creer('par-erreur', 'INCONNU')->assertHasFormErrors(['code']);

    expect(Organisation::query()->where('slug', 'par-parrain')->sole()->parrainee_par_id)->toBe($this->organisation->id)
        ->and(dansOrganisation(Organisation::query()->where('slug', 'par-promo')->sole(), fn () => Avantage::query()->sole()->libelle))->toBe('Code LIGUE25')
        ->and(Organisation::query()->where('slug', 'par-erreur')->exists())->toBeFalse();
});
