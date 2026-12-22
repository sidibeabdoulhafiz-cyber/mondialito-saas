<?php

use App\Enums\RoleOrganisation;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Pages\Reclamations as PageReclamations;
use App\Filament\Organisateur\Resources\Journal\JournalActionResource;
use App\Filament\Organisateur\Resources\Journal\Pages\ListJournal;
use App\Filament\Organisateur\Resources\Reclamations\Pages\ListReclamations;
use App\Filament\Organisateur\Resources\Reclamations\ReclamationResource;
use App\Filament\Plateforme\Resources\Comptes\Pages\ManageComptes;
use App\Models\Equipe;
use App\Models\JournalAction;
use App\Models\Organisation;
use App\Models\Reclamation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\Comptes\ExportCompte;
use App\Support\Equipes\Effectif;
use App\Support\Organisations\Staff;
use App\Support\Tournois\Reclamations;
use App\Support\Tournois\Resultats;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->admin = User::factory()->create(['name' => 'Aya Kouassi']);
    $this->president = User::factory()->create(['name' => 'Issa Traoré']);
    $this->organisation = Organisation::factory()->avecMembre($this->admin, RoleOrganisation::Administrateur)->create();
    $this->organisation->ajouterMembre($this->president, RoleOrganisation::PresidentEquipe);
    entrerDansLEspace($this->admin, $this->organisation);
    $tournoi = Tournoi::factory()->create(['statut' => StatutTournoi::EnCours]);
    $this->lions = Equipe::factory()->inscrite()->create(['tournoi_id' => $tournoi->id, 'nom' => 'Lions', 'president_id' => $this->president->id]);
    $this->aigles = Equipe::factory()->inscrite()->create(['tournoi_id' => $tournoi->id, 'nom' => 'Aigles']);
    $this->match = new Rencontre;
    $this->match->forceFill(['tournoi_id' => $tournoi->id, 'numero' => 'A1', 'equipe_domicile_id' => $this->lions->id, 'equipe_exterieur_id' => $this->aigles->id,
        'statut' => StatutRencontre::EnCours, 'score_domicile' => 1, 'score_exterieur' => 0, 'est_publie' => true])->save();
});

test('un résultat final modifié laisse une trace, pas un score en direct', function () {
    Resultats::enregistrerScore($this->match, 1, 1, terminer: true);
    expect(JournalAction::query()->where('action', 'resultat')->count())->toBe(0);

    Resultats::enregistrerScore($this->match->fresh(), 2, 1, terminer: true);
    $ligne = JournalAction::query()->where('action', 'resultat')->sole();
    expect($ligne->details)->toContain('A1')->toContain('1 - 1 devient')->and($ligne->user_id)->toBe($this->admin->id);
});

test('rôle changé et joueur retiré sont inscrits, et le journal ne se modifie pas', function () {
    $membre = User::factory()->create();
    Staff::ajouter($this->organisation, $this->admin, $membre->email, RoleOrganisation::Controleur);
    Effectif::retirer(Effectif::ajouter($this->admin, $this->lions, ['prenom' => 'Awa', 'nom' => 'Koné']));

    $lignes = JournalAction::query()->get()->keyBy('action');
    expect($lignes['role']->cible_id)->toBe($membre->id)->and($lignes['joueur']->details)->toContain('Lions')
        ->and(fn () => $lignes['role']->update(['details' => 'Rien']))->toThrow(LogicException::class)
        ->and(fn () => $lignes['role']->delete())->toThrow(LogicException::class);

    Livewire::test(ListJournal::class)->assertCanSeeTableRecords($lignes)->assertSee('Aya Kouassi');
});

test('le journal et les réclamations sont réservés aux administrateurs, chacun dans son organisation', function () {
    JournalAction::noter($this->organisation, 'tournoi', 'Chez nous');
    $autre = Organisation::factory()->avecMembre($this->admin)->create();
    entrerDansLEspace($this->admin, $autre);
    expect(JournalAction::query()->count())->toBe(0);

    $gestionnaire = User::factory()->create();
    $this->organisation->ajouterMembre($gestionnaire, RoleOrganisation::GestionnaireMatch);
    entrerDansLEspace($gestionnaire, $this->organisation);
    expect(JournalActionResource::canViewAny())->toBeFalse()->and(ReclamationResource::canViewAny())->toBeFalse();
});

test('le président conteste un match terminé, l\'administrateur répond', function () {
    Resultats::enregistrerScore($this->match, 0, 1, terminer: true);
    entrerDansLEspaceEquipe($this->president, $this->organisation);
    Livewire::test(PageReclamations::class)->callAction('reclamer', ['rencontre_id' => $this->match->id, 'motif' => 'Un joueur suspendu a joué toute la rencontre.'])->assertHasNoActionErrors();
    expect(fn () => Reclamations::deposer($this->president, $this->match->id, 'Encore une fois'))->toThrow(ValidationException::class);

    $reclamation = Reclamation::query()->sole();
    expect(fn () => Reclamations::repondre($reclamation, $this->president, true, 'Oui'))->toThrow(HttpException::class);

    entrerDansLEspace($this->admin, $this->organisation);
    Livewire::test(ListReclamations::class)->callTableAction('repondre', $reclamation, ['decision' => 'non', 'reponse' => 'Le joueur avait purgé sa suspension.'])->assertHasNoTableActionErrors();
    expect($reclamation->fresh()->statut)->toBe('rejetee');

    entrerDansLEspaceEquipe($this->president, $this->organisation);
    Livewire::test(PageReclamations::class)->assertSee('Le joueur avait purgé sa suspension.');
});

test('on ne conteste ni un match en cours, ni le match des autres', function () {
    expect(fn () => Reclamations::deposer($this->president, $this->match->id, 'Trop tôt pour contester'))->toThrow(ValidationException::class);

    Resultats::enregistrerScore($this->match, 0, 1, terminer: true);
    $autre = User::factory()->create();
    $this->organisation->ajouterMembre($autre, RoleOrganisation::PresidentEquipe);
    expect(fn () => Reclamations::deposer($autre, $this->match->id, 'Pas mon match du tout'))->toThrow(ValidationException::class);
});

test('l\'export réunit les données du compte, sans secret, et seule la plateforme le fait', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $this->president->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $donnees = ExportCompte::donnees($this->president, $superAdmin);
    $texte = json_encode($donnees, JSON_UNESCAPED_UNICODE);

    expect($donnees['compte']['email'])->toBe($this->president->email)
        ->and($donnees['equipes_presidees']->pluck('nom')->all())->toBe(['Lions'])
        ->and($donnees['organisations'][0]['organisation'])->toBe($this->organisation->nom)
        ->and($texte)->not->toContain('JBSWY3DPEHPK3PXP')->not->toContain($this->president->password)
        ->and(fn () => ExportCompte::donnees($this->president, $this->admin))->toThrow(HttpException::class);

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel('plateforme');
    Livewire::test(ManageComptes::class)->callTableAction('exporter', $this->president)->assertFileDownloaded('donnees-compte-'.$this->president->id.'.json');
});
