<?php

use App\Http\Controllers\AbonnementPushController;
use App\Http\Controllers\AchatController;
use App\Http\Controllers\AfficheController;
use App\Http\Controllers\AnnuaireController;
use App\Http\Controllers\BilletsAImprimerController;
use App\Http\Controllers\ControleHorsLigneController;
use App\Http\Controllers\EspacePublicController;
use App\Http\Controllers\FactureController;
use App\Http\Controllers\FeuilleDeMatchPdfController;
use App\Http\Controllers\NotificationSasPayController;
use App\Http\Controllers\ParrainageController;
use App\Http\Controllers\PieceIdentiteController;
use App\Http\Controllers\PlateformeController;
use App\Http\Controllers\QuitterAssistanceController;
use App\Http\Controllers\RecuWaveController;
use App\Http\Controllers\ReferencementController;
use App\Http\Controllers\SanteController;
use App\Http\Controllers\StatistiquesPubliquesController;
use App\Http\Middleware\ExigerDoubleAuthentification;
use App\Http\Middleware\MemoriserLaPage;
use App\Http\Middleware\ResoudreOrganisationParSousDomaine;
use Illuminate\Support\Facades\Route;

/*
| Espace public de chaque organisation : {slug}.{domaine}.
| Ce groupe doit rester avant les routes du domaine principal.
*/
Route::domain('{organisation}.'.config('app.domaine'))
    ->middleware(ResoudreOrganisationParSousDomaine::class)
    ->name('organisation.')
    ->group(function (): void {
        Route::get('/', [EspacePublicController::class, 'accueil'])->middleware(MemoriserLaPage::class)->name('accueil');
        Route::get('/tournois/{tournoi:slug}', [EspacePublicController::class, 'tournoi'])->middleware(MemoriserLaPage::class)->name('tournoi');
        Route::get('/tournois/{tournoi:slug}/comment-se-joue', [EspacePublicController::class, 'commentSeJoue'])->name('tournoi.comment-se-joue');
        Route::get('/tournois/{tournoi:slug}/statistiques', [StatistiquesPubliquesController::class, 'tournoi'])->middleware(MemoriserLaPage::class)->name('tournoi.statistiques');
        Route::get('/tournois/{tournoi:slug}/matchs/{rencontre:ulid}', [StatistiquesPubliquesController::class, 'match'])->withoutScopedBindings()->middleware(MemoriserLaPage::class)->name('match');
        Route::get('/statistiques', [StatistiquesPubliquesController::class, 'recherche'])->middleware('throttle:60,1')->name('statistiques');
        Route::controller(ReferencementController::class)->group(function (): void {
            Route::get('/sitemap.xml', 'plan')->name('plan');
            Route::get('/robots.txt', 'robots')->name('robots');
            Route::get('/actualites/flux.xml', 'flux')->name('actualites.flux');
        });
        Route::get('/historique', [EspacePublicController::class, 'historique'])->name('historique');
        Route::get('/palmares', [EspacePublicController::class, 'palmares'])->name('palmares');
        Route::get('/tournois/{tournoi:slug}/tv', [EspacePublicController::class, 'tv'])->middleware(MemoriserLaPage::class)->name('tournoi.tv');
        Route::get('/circuits/{circuit:slug}', [EspacePublicController::class, 'circuit'])->name('circuit');
        Route::get('/actualites', [EspacePublicController::class, 'actualites'])->name('actualites');
        Route::get('/actualites/sujet/{sujet}', [EspacePublicController::class, 'actualites'])->name('actualites.sujet');
        Route::get('/actualites/{actualite:slug}', [EspacePublicController::class, 'actualite'])->name('actualite');
        Route::middleware('throttle:30,1')->group(function (): void {
            Route::get('/tournois/{tournoi:slug}/calendrier-poules.jpg', [EspacePublicController::class, 'calendrierImage'])->name('calendrier.image');
            Route::get('/tournois/{tournoi:slug}/calendrier-poules.pdf', [EspacePublicController::class, 'calendrierPdf'])->name('calendrier.pdf');
        });
        Route::get('/visuels/actualite/{actualite:slug}/{format}.jpg', [EspacePublicController::class, 'visuelActualite'])->whereIn('format', ['lien', 'affiche'])
            ->middleware('throttle:60,1')->name('visuel.actualite');
        Route::get('/visuels/match/{rencontre}/resume.pdf', [EspacePublicController::class, 'resumeMatch'])
            ->middleware('throttle:30,1')->name('visuel.resume');
        Route::get('/visuels/match/{rencontre}/{format}.jpg', [EspacePublicController::class, 'visuelMatch'])->whereIn('format', ['lien', 'affiche'])
            ->middleware('throttle:60,1')->name('visuel.match');
        Route::middleware('throttle:20,1')->prefix('/alertes')->controller(AbonnementPushController::class)->group(function (): void {
            Route::post('/abonnement', 'enregistrer')->name('push.abonnement');
            Route::post('/abonnement/etat', 'etat')->name('push.etat');
            Route::delete('/abonnement', 'supprimer')->name('push.desabonnement');
            Route::post('/suivi', 'suivre')->name('push.suivi');
            Route::post('/suivi/etat', 'etatSuivi')->name('push.suivi.etat');
            Route::post('/renouveler', 'renouveler')->name('push.renouveler');
        });
        Route::get('/guide', [EspacePublicController::class, 'guide'])->name('guide');
        Route::get('/contact', [EspacePublicController::class, 'contact'])->name('contact');
        Route::post('/contact', [EspacePublicController::class, 'envoyerContact'])->middleware('throttle:5,10')->name('contact.envoyer');
        Route::get('/annonce/{annonce:ulid}', [EspacePublicController::class, 'clicAnnonce'])->middleware('throttle:30,1')->name('annonce');
        Route::get('/clubs/{club:slug}', [EspacePublicController::class, 'club'])->name('club');
        Route::get('/entraineurs/{entraineur:slug}', [EspacePublicController::class, 'entraineur'])->name('entraineur');
        Route::get('/presidents/{president}', [EspacePublicController::class, 'president'])->whereUlid('president')->name('president');
        Route::get('/joueurs/{sportif:slug}', [EspacePublicController::class, 'carriere'])->name('carriere');
        Route::get('/billets', [EspacePublicController::class, 'billetterie'])->name('billetterie');
        Route::get('/billets/{offre}', [EspacePublicController::class, 'billets'])->name('billets');
        // Achat sans compte : la clé secrète du lien ouvre l'achat.
        Route::controller(AchatController::class)->group(function (): void {
            Route::post('/billets/{offre}', 'commander')->middleware('throttle:10,5')->name('billets.commander');
            Route::post('/votes/{vote:slug}', 'voter')->middleware('throttle:20,5')->name('vote.voter');
            Route::middleware('throttle:60,1')->prefix('/achats/{cle}')->group(function (): void {
                Route::get('/', 'voir')->name('achat');
                Route::get('/payer', 'payer')->name('achat.payer');
                Route::post('/simuler', 'simuler')->name('achat.simuler');
                Route::post('/recu', 'envoyerRecu')->middleware('throttle:6,1')->name('achat.recu');
                Route::post('/annuler', 'annuler')->name('achat.annuler');
                Route::get('/billets', 'billets')->name('achat.billets');
            });
            Route::get('/a/{code}/{offre?}', 'affilie')->middleware('throttle:60,1')->where('code', '[a-z0-9]{4,20}')->name('affilie');
            Route::get('/affiliation/{cle}', 'affiliation')->middleware('throttle:60,1')->name('affiliation');
        });
        Route::get('/votes', [EspacePublicController::class, 'votes'])->name('votes');
        Route::get('/votes/{vote:slug}', [EspacePublicController::class, 'vote'])->name('vote');
        Route::get('/{page}', [EspacePublicController::class, 'pageLegale'])->whereIn('page', ['confidentialite', 'conditions-utilisation', 'cookies'])
            ->name('legal');
        Route::get('/licence/{numero}', [EspacePublicController::class, 'licence'])->where('numero', '[A-Za-z0-9\-]{4,30}')
            ->middleware('throttle:60,1')->name('licence');
    });

// Liste des équipes inscrites d'un tournoi (PDF), pour l'organisation.
Route::middleware(['throttle:20,1', ExigerDoubleAuthentification::class])->get('/organisateur/{organisation:slug}/tournois/{tournoi}/equipes-inscrites.pdf', [FeuilleDeMatchPdfController::class, 'equipes'])
    ->name('tournoi.equipes.pdf');

// Pièce jointe d'une réponse au formulaire de contact, pour le staff de l'organisation.
Route::middleware(['throttle:30,1', ExigerDoubleAuthentification::class])->get('/organisateur/{organisation:slug}/contact/piece/{historique}', [FeuilleDeMatchPdfController::class, 'pieceContact'])
    ->whereNumber('historique')->name('contact.piece');

// Documents imprimables d'un match (PDF), pour l'organisation.
Route::middleware(['throttle:20,1', ExigerDoubleAuthentification::class])->prefix('/organisateur/{organisation:slug}/matchs/{rencontre}')->group(function (): void {
    Route::get('/feuille.pdf', [FeuilleDeMatchPdfController::class, 'feuille'])->name('rencontre.feuille.pdf');
    Route::get('/fiche-a-cocher.pdf', [FeuilleDeMatchPdfController::class, 'fiche'])->name('rencontre.fiche.pdf');
});

// Contrôle des billets sans connexion : page gardée par le téléphone, liste signée, envoi des entrées.
Route::domain(config('app.domaine'))->middleware(ExigerDoubleAuthentification::class)->prefix('/organisateur/{organisation:slug}/controle-sans-connexion')
    ->controller(ControleHorsLigneController::class)->name('controle.')->group(function (): void {
        Route::get('/', 'page')->middleware('throttle:60,1')->name('hors-ligne');
        Route::get('/liste', 'liste')->middleware('throttle:20,1')->name('liste');
        Route::post('/entrees', 'entrees')->middleware('throttle:120,1')->name('entrees');
    });

// Billets d'une commande, un par page, avec leurs QR codes : pour l'acheteur seulement.
Route::domain(config('app.domaine'))->middleware('throttle:30,1')->get('/espace/{organisation:slug}/commandes/{commande}/billets', BilletsAImprimerController::class)->name('billets.imprimer');

// Accueil de la plateforme : annuaire des tournois. Seulement sur le domaine principal.
Route::domain(config('app.domaine'))->middleware('throttle:60,1')->get('/', AnnuaireController::class)->name('annuaire');

// Présentation aux organisateurs et partenaires de la plateforme.
Route::domain(config('app.domaine'))->middleware('throttle:60,1')->controller(PlateformeController::class)->group(function (): void {
    Route::get('/organiser-un-tournoi', 'organiser')->name('organiser');
    Route::get('/organiser-un-tournoi/{sujet}', 'sujet')->name('organiser.sujet');
    Route::get('/partenaires', 'partenaires')->name('partenaires');
});

Route::domain(config('app.domaine'))->controller(ReferencementController::class)->group(function (): void {
    Route::get('/robots.txt', 'robots')->name('robots');
    Route::get('/sitemap.xml', 'planDeLaPlateforme')->name('plan');
});

// Lien de parrainage d'un organisateur.
Route::domain(config('app.domaine'))->middleware('throttle:30,1')->get('/parrainage/{code}', ParrainageController::class)->where('code', '[a-z0-9]{6,12}')->name('parrainage');

// Notifications signées de SasPay : une adresse par organisation, à déclarer dans son compte SasPay.
Route::domain(config('app.domaine'))->middleware('throttle:120,1')->prefix('/webhooks/saspay/{organisation:ulid}')->controller(NotificationSasPayController::class)->group(function (): void {
    Route::get('/', 'enLigne')->name('webhooks.saspay.essai');
    Route::post('/', 'recevoir')->name('webhooks.saspay');
});

// Reçu Wave envoyé par un client : jamais public, pour les administrateurs de l'organisation.
Route::domain(config('app.domaine'))->middleware(['throttle:60,1', ExigerDoubleAuthentification::class])->get('/organisateur/{organisation:slug}/paiements/{reference}/recu', RecuWaveController::class)->name('paiements.recu');

// Affiches du studio et visuels livrés : pour les responsables de l'organisation.
Route::domain(config('app.domaine'))->middleware(['throttle:300,1', ExigerDoubleAuthentification::class])->controller(AfficheController::class)->prefix('/organisateur/{organisation:slug}')->group(function (): void {
    Route::get('/affiches/apercu/{modele}/{type}', 'apercu')->whereNumber('modele')->name('affiche.apercu');
    Route::get('/affiches/{affiche}/{format}', 'affiche')->whereIn('format', ['portrait', 'story', 'carre', 'impression'])->name('affiche');
    Route::get('/conceptions/{conception}/fichier', 'conception')->whereNumber('conception')->name('conception');
});

// État du site, pour la mise en ligne et la surveillance extérieure. Sans session : elle répond même si la base est en panne.
Route::domain(config('app.domaine'))->middleware('throttle:60,1')->withoutMiddleware('web')->get('/sante', SanteController::class)->name('sante');

// Pièce d'identité d'un organisateur : pour la plateforme seulement, jusqu'à sa décision.
Route::domain(config('app.domaine'))->middleware('throttle:60,1')->get('/plateforme/identites/{verification}/{face}', PieceIdentiteController::class)
    ->whereNumber('verification')->whereIn('face', ['recto', 'verso'])->name('identite.photo');

// Fin de l'aide apportée à une organisation par un super administrateur.
Route::domain(config('app.domaine'))->middleware('throttle:30,1')->post('/plateforme/assistance/quitter', QuitterAssistanceController::class)->name('assistance.quitter');

// Facture d'un organisateur : elle reste ouverte quand sa gestion est suspendue, pour qu'il puisse payer.
Route::domain(config('app.domaine'))->middleware(['throttle:30,1', ExigerDoubleAuthentification::class])->controller(FactureController::class)->group(function (): void {
    Route::get('/factures/{ulid}', 'voir')->name('facture');
    Route::post('/factures/{ulid}/paiement', 'declarer')->name('facture.declarer');
});
