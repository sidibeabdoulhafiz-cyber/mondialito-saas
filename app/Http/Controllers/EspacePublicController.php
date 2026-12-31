<?php

namespace App\Http\Controllers;

use App\Enums\Fonction;
use App\Enums\FormatTournoi;
use App\Enums\StatutEquipe;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Filament\Equipe\Pages\Billetterie as PageBilletterie;
use App\Filament\Equipe\Pages\MonEspace;
use App\Filament\Equipe\Pages\Votes as PageVotes;
use App\Filament\Organisateur\Resources\PagesLegales\PageLegaleResource;
use App\Models\Actualite;
use App\Models\Annonce;
use App\Models\Circuit;
use App\Models\Club;
use App\Models\Diapo;
use App\Models\Distinction;
use App\Models\Entraineur;
use App\Models\Licence;
use App\Models\OffreBillet;
use App\Models\PageLegale;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Sportif;
use App\Models\Tournoi;
use App\Models\User;
use App\Models\Vote;
use App\Support\Actualites;
use App\Support\Carrieres\Carrieres;
use App\Support\Contact\Contact;
use App\Support\Guide;
use App\Support\OrganisationCourante;
use App\Support\Paiements\Paiements;
use App\Support\QrPng;
use App\Support\Tournois\Barrages;
use App\Support\Tournois\Classement;
use App\Support\Tournois\ClassementCircuit;
use App\Support\Tournois\FeuilleDeMatch;
use App\Support\Tournois\Palmares;
use App\Support\Tournois\ParcoursPrevu;
use App\Support\Tournois\PhaseFinale;
use App\Support\Tournois\Regles;
use App\Support\Tournois\SchemaTournoi;
use App\Support\Ventes\Affiliation;
use App\Support\Visuels\AfficheCalendrier;
use App\Support\Visuels\ResumeMatch;
use App\Support\Visuels\VisuelPartage;
use App\Support\Votes\Votes;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pages publiques d'une organisation, servies sur son sous-domaine.
 */
class EspacePublicController extends Controller
{
    public function accueil(OrganisationCourante $organisationCourante): View
    {
        $tournois = Tournoi::query()
            ->publics()
            ->orderByDesc('est_epingle')
            ->orderBy('ordre_epingle')
            ->orderByRaw('case statut when ? then 0 when ? then 1 else 2 end', [StatutTournoi::EnCours->value, StatutTournoi::Ouvert->value])
            ->orderByDesc('date_debut')
            ->get();

        $actualites = Actualites::ouvertes($organisationCourante->get())
            ? Actualite::query()->publiees()->orderByDesc('a_la_une')->latest('published_at')->limit(3)->get() : new Collection;

        return view('organisation.accueil', [
            'diapos' => Diapo::pourAccueil($actualites->where('a_la_une', true)),
            'annonces' => Annonce::pour($organisationCourante->get(), 'accueil'),
            'organisation' => $organisationCourante->get(),
            'tournois' => $tournois->groupBy(fn (Tournoi $tournoi): string => match ($tournoi->statut) {
                StatutTournoi::EnCours => 'En cours', StatutTournoi::Ouvert => 'Inscriptions ouvertes', StatutTournoi::Termine => 'Terminés', default => 'À venir',
            }),
            'aDesBillets' => $organisationCourante->get()->aLaFonction(Fonction::Billetterie) && OffreBillet::query()->enVente()->exists(),
            'aDesVotes' => $organisationCourante->get()->aLaFonction(Fonction::VotesGratuits) && Vote::query()->publies()->exists(),
            'circuits' => $organisationCourante->get()->aLaFonction(Fonction::GrandsOrganisateurs) ? Circuit::query()->publies()->orderBy('nom')->get() : collect(),
            'actualites' => $actualites,
        ]);
    }

    /**
     * Historique (repris de Mondialito Sports) : les éditions terminées, leur champion, leur meilleur buteur et leurs
     * chiffres.
     */
    public function historique(OrganisationCourante $organisationCourante): View
    {
        abort_unless($organisationCourante->get()->aLaFonction(Fonction::Palmares), 404);
        $tournois = Tournoi::query()->where('statut', StatutTournoi::Termine)
            ->with(['distinctions' => fn ($query) => $query->validees()->with(['equipe', 'joueur'])])->orderByDesc('date_debut')->get();

        return view('organisation.historique', [
            'organisation' => $organisationCourante->get(),
            'tournois' => $tournois,
            'chiffres' => $tournois->mapWithKeys(fn (Tournoi $tournoi): array => [$tournoi->id => Palmares::chiffres($tournoi)]),
        ]);
    }

    /**
     * Palmarès (repris de Mondialito Sports) : titres et distinctions validés, par édition, et équipes les plus
     * titrées ; ?q= pour chercher une équipe, un joueur ou un tournoi.
     */
    public function palmares(OrganisationCourante $organisationCourante, Request $request): View
    {
        abort_unless($organisationCourante->get()->aLaFonction(Fonction::Palmares), 404);
        $recherche = mb_strtolower(trim($request->string('q')->limit(80, '')->toString()));
        $distinctions = Distinction::query()->validees()->whereHas('tournoi', fn ($query) => $query->where('statut', StatutTournoi::Termine))
            ->with(['tournoi', 'equipe', 'joueur'])->get()
            ->filter(fn (Distinction $distinction): bool => $recherche === '' || str_contains(mb_strtolower($distinction->equipe?->nom.' '.$distinction->joueur?->prenom.' '.$distinction->joueur?->nom.' '.$distinction->tournoi?->nom), $recherche));

        return view('organisation.palmares', [
            'organisation' => $organisationCourante->get(),
            'recherche' => $recherche,
            'editions' => $distinctions->groupBy('tournoi_id')
                ->map(fn ($groupe): array => ['tournoi' => $groupe->first()->tournoi, 'distinctions' => $groupe->sortBy('ordre')->values()])
                ->sortByDesc(fn (array $edition) => $edition['tournoi']->date_debut)->values(),
            'titrees' => $recherche === '' ? Palmares::equipesTitrees() : collect(),
            'aucunHistorique' => ! Tournoi::query()->where('statut', StatutTournoi::Termine)->exists(),
        ]);
    }

    /**
     * Liste des actualités publiées (reprise de Mondialito Sports), par catégorie si demandé.
     */
    public function actualites(OrganisationCourante $organisationCourante, Request $request, ?string $sujet = null): View
    {
        abort_unless(Actualites::ouvertes($organisationCourante->get()), 404);
        $categorie = $request->string('categorie')->limit(60, '')->toString() ?: null;
        $recherche = trim($request->string('q')->limit(80, '')->toString());
        // Page « sujet » : les articles qui partagent un mot-clé.
        $duSujet = $sujet === null ? null : Actualite::query()->publiees()->whereNotNull('mots_cles')->get(['id', 'mots_cles'])
            ->filter(fn (Actualite $actualite): bool => isset($actualite->sujets()[$sujet]));
        abort_if($duSujet?->isEmpty() ?? false, 404);

        return view('organisation.actualites', [
            'sujet' => $duSujet?->first()->sujets()[$sujet],
            'recherche' => $recherche,
            'annonces' => Annonce::pour($organisationCourante->get(), 'actualites'),
            'organisation' => $organisationCourante->get(),
            'categorie' => $categorie,
            'categories' => Actualite::query()->publiees()->whereNotNull('categorie')->distinct()->orderBy('categorie')->pluck('categorie'),
            'actualites' => Actualite::query()->publiees()->when($categorie, fn ($query) => $query->where('categorie', $categorie))
                ->when($duSujet, fn ($query) => $query->whereKey($duSujet->modelKeys()))
                ->when($recherche !== '', fn ($query) => $query->whereAny(['titre', 'contenu', 'mots_cles'], 'like', '%'.addcslashes($recherche, '%_\\').'%'))
                ->latest('published_at')->paginate(12)->withQueryString(),
        ]);
    }

    public function actualite(OrganisationCourante $organisationCourante, Actualite $actualite): View
    {
        abort_unless(Actualites::ouvertes($organisationCourante->get())
            && $actualite->est_publie && (! $actualite->published_at || $actualite->published_at->isPast()), 404);

        return view('organisation.actualite', [
            'annonces' => Annonce::pour($organisationCourante->get(), 'actualites', $actualite->tournoi),
            'organisation' => $organisationCourante->get(),
            'tournoiDeLaPage' => $actualite->tournoi,
            'actualite' => $actualite->load('tournoi'),
            'autres' => Actualite::query()->publiees()->whereKeyNot($actualite->id)->latest('published_at')->limit(3)->get(),
        ]);
    }

    public function tournoi(OrganisationCourante $organisationCourante, Tournoi $tournoi): View
    {
        abort_unless($tournoi->statut->estPublic(), 404);

        return view('organisation.tournoi', [
            'tournoiDeLaPage' => $tournoi,
            'diapos' => Diapo::pourTournoi($tournoi),
            'annonces' => Annonce::pour($organisationCourante->get(), 'tournoi', $tournoi),
            'statistiques' => $organisationCourante->get()->aLaFonction(Fonction::Classements),
            'partage' => $organisationCourante->get()->aLaFonction(Fonction::PartageWhatsapp),
            'organisation' => $organisationCourante->get(),
            'tournoi' => $tournoi,
            'inscriptionsOuvertes' => $tournoi->statut === StatutTournoi::Ouvert,
            // Score en direct : la page écoute le tournoi tant qu'il se joue.
            'enDirect' => $tournoi->statut === StatutTournoi::EnCours,
            // L'inscription se fait dans l'espace équipe, sur le domaine principal.
            'lienInscription' => MonEspace::getUrl(['tournoi' => $tournoi->ulid], panel: 'equipe', tenant: $organisationCourante->get()),
            'equipesInscrites' => $tournoi->equipes()->with(['club', 'ficheEntraineur'])->where('statut', StatutEquipe::Inscrite)->orderBy('nom')->get(),
            // Les poules ne sont publiées qu'une fois le tirage fait.
            'poules' => $tournoi->tirageFait() ? $tournoi->poules()->with('equipes.club')->get() : collect(),
            'classements' => $tournoi->rencontres()->dePoule()->exists()
                ? $tournoi->poules()->get()->each->setRelation('tournoi', $tournoi)->mapWithKeys(fn (Poule $poule): array => [$poule->id => Classement::dePoule($poule)])
                : collect(),
            'tableau' => PhaseFinale::tours($tournoi, publiesSeulement: true),
            'barrages' => Barrages::liste($tournoi),
            'buteurs' => FeuilleDeMatch::meilleursButeurs($tournoi),
            'votes' => $organisationCourante->get()->aLaFonction(Fonction::VotesGratuits)
                ? Vote::query()->publies()->where('tournoi_id', $tournoi->id)->latest()->get() : collect(),
            'billets' => $organisationCourante->get()->aLaFonction(Fonction::Billetterie)
                ? OffreBillet::query()->enVente()->where(fn ($query) => $query->where('tournoi_id', $tournoi->id)->orWhere('visible_autres_tournois', true))
                    ->with(['rencontre.equipeDomicile', 'rencontre.equipeExterieur'])->orderBy('id')->get() : collect(),
            'palmares' => ! $organisationCourante->get()->aLaFonction(Fonction::Palmares) ? collect() : Distinction::query()->validees()->where('tournoi_id', $tournoi->id)->with(['equipe', 'joueur'])->orderBy('ordre')->get(),
            'rencontres' => $tournoi->rencontres()->dePoule()->with(['equipeDomicile', 'equipeExterieur', 'poule'])
                ->orderBy('journee')->orderBy('numero')->get()->groupBy('journee'),
        ]);
    }

    /**
     * Classement général d'un circuit de tournois.
     */
    public function circuit(OrganisationCourante $organisationCourante, Circuit $circuit): View
    {
        $organisation = $organisationCourante->get();
        abort_unless($circuit->est_publie && $organisation->aLaFonction(Fonction::GrandsOrganisateurs), 404);

        return view('organisation.circuit', [
            'organisation' => $organisation,
            'circuit' => $circuit,
            'tournois' => $circuit->tournois()->publics()->get(),
            'classement' => ClassementCircuit::de($circuit),
        ]);
    }

    /**
     * Mode TV (cahier des charges, forfait des grands organisateurs) : écran géant ou télévision au bord du terrain.
     * Les écrans défilent seuls et les scores arrivent en direct.
     */
    public function tv(OrganisationCourante $organisationCourante, Tournoi $tournoi): View
    {
        $organisation = $organisationCourante->get();
        abort_unless($tournoi->statut->estPublic() && $organisation->aLaFonction(Fonction::GrandsOrganisateurs), 404);
        $matchs = $tournoi->rencontres()->publies()->with(['equipeDomicile', 'equipeExterieur', 'poule', 'tournoi'])->get();

        return view('organisation.tv', [
            'tournoiDeLaPage' => $tournoi,
            'organisation' => $organisation,
            'tournoi' => $tournoi,
            'enDirect' => $tournoi->statut === StatutTournoi::EnCours,
            'listes' => array_filter([
                'En direct' => $matchs->where('statut', StatutRencontre::EnCours)->values(),
                'Prochains matchs' => $matchs->where('statut', StatutRencontre::Planifie)->filter(fn (Rencontre $match): bool => $match->date_heure?->isAfter(now()->subHours(2)) ?? false)
                    ->sortBy('date_heure')->take(6)->values(),
                'Derniers résultats' => $matchs->where('statut', StatutRencontre::Termine)->sortByDesc('date_heure')->take(6)->values(),
            ], fn ($liste): bool => $liste->isNotEmpty()),
            'classements' => $tournoi->rencontres()->dePoule()->exists()
                ? $tournoi->poules()->get()->each->setRelation('tournoi', $tournoi)->mapWithKeys(fn (Poule $poule): array => [$poule->nom => Classement::dePoule($poule)]) : collect(),
            'buteurs' => FeuilleDeMatch::meilleursButeurs($tournoi, 5),
            'annonces' => Annonce::pour($organisationCourante->get(), 'tournoi', $tournoi),
        ]);
    }

    /**
     * Tous les billets en vente (repris de Mondialito Sports : une page à partager).
     */
    public function billetterie(OrganisationCourante $organisationCourante): View
    {
        abort_unless($organisationCourante->get()->aLaFonction(Fonction::Billetterie), 404);

        return view('organisation.billetterie', [
            'organisation' => $organisationCourante->get(),
            'offres' => OffreBillet::query()->enVente()->with(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur'])->orderBy('id')->get(),
        ]);
    }

    /**
     * Tous les votes publiés (repris de Mondialito Sports).
     */
    public function votes(OrganisationCourante $organisationCourante): View
    {
        abort_unless($organisationCourante->get()->aLaFonction(Fonction::VotesGratuits), 404);

        return view('organisation.votes', [
            'organisation' => $organisationCourante->get(),
            'votes' => Vote::query()->publies()->with('tournoi')->latest()->get(),
        ]);
    }

    /**
     * Page publique d'un vote (reprise de Mondialito Sports) : candidats, résultats si publics, et lien pour voter
     * depuis l'espace équipe, où chaque compte a une voix.
     */
    public function vote(OrganisationCourante $organisationCourante, Vote $vote): View
    {
        $organisation = $organisationCourante->get();
        abort_unless($vote->est_publie && $organisation->aLaFonction(Fonction::VotesGratuits), 404);

        return view('organisation.vote', [
            'tournoiDeLaPage' => $vote->tournoi,
            'organisation' => $organisation,
            'vote' => $vote->load('tournoi'),
            'resultats' => $vote->resultats_publics ? Votes::resultats($vote) : null,
            'candidats' => $vote->candidats()->get(),
            'paiementOuvert' => $organisation->aLaFonction(Fonction::VotesPayants) && Paiements::estOuvert(),
            'lienVoter' => PageVotes::getUrl(panel: 'equipe', tenant: $organisation),
        ]);
    }

    /**
     * Page publique d'une offre de billets (reprise de Mondialito Sports) ; l'achat se fait ici sans compte (voir
     * AchatController), ou dans l'espace équipe.
     */
    public function billets(OrganisationCourante $organisationCourante, OffreBillet $offre): View
    {
        $organisation = $organisationCourante->get();
        abort_unless($offre->est_active && $offre->tournoi->statut->estPublic() && $organisation->aLaFonction(Fonction::Billetterie), 404);

        return view('organisation.billets', [
            'tournoiDeLaPage' => $offre->tournoi,
            'organisation' => $organisation,
            'offre' => $offre,
            'restantes' => $offre->placesRestantes(),
            'motifFermee' => $offre->motifFermee(),
            'lienAchat' => PageBilletterie::getUrl(['action' => 'acheter', 'actionArguments' => array_filter(['offre' => $offre->ulid, 'par' => request()->cookie(Affiliation::COOKIE)])], panel: 'equipe', tenant: $organisation),
        ]);
    }

    /**
     * Bilan d'un club (repris de Mondialito Sports), commun à toutes les organisations.
     */
    public function club(OrganisationCourante $organisationCourante, Club $club): View
    {
        $bilan = Carrieres::bilanClub($club);
        abort_if($bilan['saisons']->isEmpty(), 404);

        return view('organisation.club', [
            'organisation' => $organisationCourante->get(),
            'club' => $club,
            'saisons' => $bilan['saisons'],
            'totaux' => $bilan['totaux'],
        ]);
    }

    /**
     * Bilan d'un entraîneur sur toutes les équipes qu'il a entraînées (repris de Mondialito Sports).
     */
    public function entraineur(OrganisationCourante $organisationCourante, Entraineur $entraineur): View
    {
        return $this->responsable($organisationCourante, 'entraineur', $entraineur->id, $entraineur->nom);
    }

    /**
     * Bilan d'un président sur toutes les équipes qu'il a présidées ; seul son nom est affiché.
     */
    public function president(OrganisationCourante $organisationCourante, string $president): View
    {
        $utilisateur = User::query()->where('ulid', $president)->firstOrFail();

        return $this->responsable($organisationCourante, 'president', $utilisateur->id, $utilisateur->name);
    }

    private function responsable(OrganisationCourante $organisationCourante, string $role, int $id, string $nom): View
    {
        $bilan = Carrieres::bilanResponsable($role, $id);
        abort_if($bilan['saisons']->isEmpty(), 404);

        return view('organisation.responsable', [
            'organisation' => $organisationCourante->get(),
            'nom' => $nom,
            'libelle' => $role === 'president' ? 'Président d’équipe' : 'Entraîneur',
            'saisons' => $bilan['saisons'],
            'totaux' => $bilan['totaux'],
        ]);
    }

    /**
     * Carrière d'un sportif (reprise de Mondialito Sports), commune à toutes les organisations.
     */
    public function carriere(OrganisationCourante $organisationCourante, Sportif $sportif): View
    {
        $bilan = Carrieres::bilan($sportif);
        abort_if($bilan['saisons']->isEmpty(), 404);

        return view('organisation.carriere', [
            'organisation' => $organisationCourante->get(),
            'sportif' => $sportif,
            'saisons' => $bilan['saisons'],
            'totaux' => $bilan['totaux'],
        ]);
    }

    /**
     * Visuel de partage d'un match publié (repris de Mondialito Sports) ; ?telecharger=1 pour le télécharger.
     */
    public function visuelMatch(OrganisationCourante $organisationCourante, Rencontre $rencontre, string $format): BinaryFileResponse
    {
        abort_unless($rencontre->est_publie && $organisationCourante->get()->aLaFonction(Fonction::PartageWhatsapp)
            && $rencontre->tournoi?->statut->estPublic(), 404);
        $chemin = VisuelPartage::match($rencontre, $format);
        abort_unless($chemin !== null, 503, 'La création des visuels est indisponible sur ce serveur (extension GD).');
        $entetes = ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=3600'];

        return request()->boolean('telecharger')
            ? response()->download($chemin, Str::slug($rencontre->affiche()).'-'.$format.'.jpg', $entetes)
            : response()->file($chemin, $entetes);
    }

    /**
     * Résumé du match en PDF (repris de Mondialito Sports) : score, buteurs, cartons, terrain, arbitre ; ?telecharger=1.
     */
    public function resumeMatch(OrganisationCourante $organisationCourante, Rencontre $rencontre): Response
    {
        abort_unless($rencontre->est_publie && $organisationCourante->get()->aLaFonction(Fonction::PartageWhatsapp)
            && $rencontre->tournoi?->statut->estPublic() && $rencontre->statut === StatutRencontre::Termine, 404);
        $pdf = ResumeMatch::pdf($rencontre);
        abort_unless($pdf !== null, 503, 'La création du PDF est indisponible sur ce serveur (extension GD).');

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'public, max-age=600',
            'Content-Disposition' => (request()->boolean('telecharger') ? 'attachment' : 'inline').'; filename="resume-'.Str::slug($rencontre->affiche()).'.pdf"']);
    }

    /**
     * Visuel d'un article publié (repris de Mondialito Sports) ; ?telecharger=1 pour le télécharger.
     */
    public function visuelActualite(OrganisationCourante $organisationCourante, Actualite $actualite, string $format): BinaryFileResponse
    {
        abort_unless(Actualites::ouvertes($organisationCourante->get()) && $organisationCourante->get()->aLaFonction(Fonction::PartageWhatsapp)
            && Actualite::query()->publiees()->whereKey($actualite->id)->exists(), 404);
        $chemin = VisuelPartage::actualite($actualite, $format);
        abort_unless($chemin !== null, 503, 'La création des visuels est indisponible sur ce serveur (extension GD).');
        $entetes = ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=3600'];

        return request()->boolean('telecharger')
            ? response()->download($chemin, 'actualite-'.Str::limit($actualite->slug, 60, '').'-'.$format.'.jpg', $entetes)
            : response()->file($chemin, $entetes);
    }

    /**
     * Affiche « Calendrier des matchs de poules » (repris de Mondialito Sports) : une page en image (?page=2…),
     * ?poule= pour une seule poule, ?telecharger=1 pour la télécharger.
     */
    public function calendrierImage(Tournoi $tournoi): BinaryFileResponse
    {
        [$poule, $pages] = $this->preparerCalendrier($tournoi);
        $numero = max(1, min(count($pages), request()->integer('page', 1)));
        $nom = AfficheCalendrier::nomFichier($tournoi, $poule).(count($pages) > 1 ? '-page-'.$numero : '').'.jpg';
        $entetes = ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=3600'];

        return request()->boolean('telecharger') ? response()->download($pages[$numero - 1], $nom, $entetes) : response()->file($pages[$numero - 1], $entetes);
    }

    public function calendrierPdf(Tournoi $tournoi): Response
    {
        [$poule] = $this->preparerCalendrier($tournoi);

        return response((string) AfficheCalendrier::pdf($tournoi, $poule), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => (request()->boolean('telecharger') ? 'attachment' : 'inline').'; filename="'.AfficheCalendrier::nomFichier($tournoi, $poule).'.pdf"',
        ]);
    }

    /**
     * @return array{0: ?Poule, 1: list<string>}
     */
    private function preparerCalendrier(Tournoi $tournoi): array
    {
        abort_unless($tournoi->statut->estPublic(), 404);
        $poule = request()->filled('poule') ? $tournoi->poules()->findOrFail(request()->integer('poule')) : null;
        $pages = AfficheCalendrier::pages($tournoi, $poule);
        abort_unless($pages !== [], 503, 'La création des visuels est indisponible sur ce serveur (extension GD).');

        return [$poule, $pages];
    }

    /**
     * Guide d'utilisation du public et des présidents (repris de Mondialito Sports).
     */
    public function guide(OrganisationCourante $organisationCourante): View
    {
        return view('organisation.guide', [
            'organisation' => $organisationCourante->get(),
            'chapitres' => Guide::chapitres($organisationCourante->get()),
            'lienEspace' => MonEspace::getUrl(panel: 'equipe', tenant: $organisationCourante->get()),
        ]);
    }

    /**
     * Formulaire de contact de l'organisation (repris de Mondialito Sports).
     */
    public function contact(OrganisationCourante $organisationCourante): View
    {
        return view('organisation.contact', ['organisation' => $organisationCourante->get()]);
    }

    public function envoyerContact(OrganisationCourante $organisationCourante, Request $request): RedirectResponse
    {
        // Champ invisible : rempli seulement par les robots.
        if ($request->filled('site_web')) {
            return back()->with('succes', 'Merci, votre message est bien parti.');
        }

        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'sujet' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $demande = Contact::creer($organisationCourante->get(), $donnees);

        return back()->with('succes', 'Merci, votre message est bien parti. Sa référence : '.$demande->reference.' (envoyée aussi par e-mail).');
    }

    /**
     * Clic sur une annonce (repris de Mondialito Sports) : compté puis redirigé vers le site du partenaire.
     */
    public function clicAnnonce(OrganisationCourante $organisationCourante, Annonce $annonce): RedirectResponse
    {
        abort_unless($organisationCourante->get()->aLaFonction(Fonction::GrandsOrganisateurs)
            && $annonce->estEnLigne() && $annonce->lien && preg_match('#^https?://#i', $annonce->lien), 404);
        $annonce->increment('clics');

        return redirect()->away($annonce->lien);
    }

    /**
     * Pages légales de l'organisation (reprises de Mondialito Sports) : son texte, sinon le texte par défaut.
     */
    public function pageLegale(OrganisationCourante $organisationCourante, string $page): View
    {
        $slug = array_search($page, PageLegaleResource::ADRESSES, true);
        abort_if($slug === false, 404);

        $organisation = $organisationCourante->get();
        $pageLegale = PageLegale::trouver($slug);

        return view('organisation.page-legale', [
            'organisation' => $organisation,
            'titre' => $pageLegale->titre,
            'contenu' => $pageLegale->contenuAffiche($organisation),
            'majLe' => ($pageLegale->updated_at ?? now())->translatedFormat('j F Y'),
        ]);
    }

    /**
     * Carte de licence publique (reprise de Mondialito Sports) : un arbitre ou un adversaire vérifie qu'un joueur
     * est bien licencié en scannant le QR code. Non indexée : ce sont des données personnelles.
     */
    public function licence(OrganisationCourante $organisationCourante, string $numero): View
    {
        $licence = Licence::query()->with(['joueur', 'equipe', 'tournoi'])->where('numero_licence', strtoupper($numero))->firstOrFail();
        $qr = QrPng::donnees(url()->current(), 280);

        return view('organisation.licence', [
            'tournoiDeLaPage' => $licence->tournoi,
            'organisation' => $organisationCourante->get(),
            'licence' => $licence,
            'joueur' => $licence->joueur,
            'valide' => $licence->estValide(),
            'qr' => $qr ? 'data:image/png;base64,'.base64_encode($qr) : null,
        ]);
    }

    /**
     * « Comment se joue le tournoi » : le règlement et le parcours prévu, publiés avant le premier match.
     */
    public function commentSeJoue(OrganisationCourante $organisationCourante, Tournoi $tournoi): View
    {
        abort_unless($tournoi->statut->estPublic(), 404);

        $format = $tournoi->format ?? FormatTournoi::PoulesEtPhaseFinale;

        return view('organisation.comment-se-joue', [
            'tournoiDeLaPage' => $tournoi,
            'organisation' => $organisationCourante->get(),
            'tournoi' => $tournoi,
            'format' => $format,
            'schemaPoules' => $format->aDesPoules() ? SchemaTournoi::poules($tournoi) : null,
            'elimination' => $format === FormatTournoi::EliminationDirecte ? ParcoursPrevu::elimination((int) $tournoi->max_equipes) : null,
            'parcours' => $format->estParTours() ? ParcoursPrevu::pour($tournoi) : [],
            'reglesStandard' => $format->aDesPoules() ? null : ParcoursPrevu::reglesStandard($tournoi),
            'criteresPoules' => Regles::pour($tournoi, Regles::cles('groupes')),
            'criteresGeneraux' => Regles::generales($tournoi),
            'bareme' => Regles::bareme($tournoi),
        ]);
    }
}
