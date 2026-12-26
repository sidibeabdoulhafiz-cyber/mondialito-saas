<?php

namespace App\Http\Controllers;

use App\Enums\Fonction;
use App\Enums\StatutEquipe;
use App\Enums\StatutRencontre;
use App\Models\Annonce;
use App\Models\Club;
use App\Models\Entraineur;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Rencontre;
use App\Models\Sportif;
use App\Models\Tournoi;
use App\Models\User;
use App\Support\OrganisationCourante;
use App\Support\Tournois\StatistiquesTournoi;
use App\Support\Visuels\ResumeMatch;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Page d'un match, statistiques d'un tournoi et recherche de carrières (repris de Mondialito Sports).
 */
class StatistiquesPubliquesController extends Controller
{
    /** Onglets de la recherche : colonnes où chercher, adresse des fiches. */
    private const ONGLETS = [
        'joueurs' => ['libelle' => 'Joueurs', 'modele' => Sportif::class, 'colonnes' => ['nom', 'prenom'], 'adresse' => '/joueurs/'],
        'equipes' => ['libelle' => 'Équipes', 'modele' => Club::class, 'colonnes' => ['nom'], 'adresse' => '/clubs/'],
        'presidents' => ['libelle' => 'Présidents', 'modele' => User::class, 'colonnes' => ['name'], 'adresse' => '/presidents/'],
        'entraineurs' => ['libelle' => 'Entraîneurs', 'modele' => Entraineur::class, 'colonnes' => ['nom'], 'adresse' => '/entraineurs/'],
    ];

    /**
     * Page d'un match publié : score, buteurs, cartons, partage.
     */
    public function match(OrganisationCourante $organisationCourante, Tournoi $tournoi, Rencontre $rencontre): View
    {
        abort_unless($tournoi->statut->estPublic() && $rencontre->tournoi_id === $tournoi->id && $rencontre->est_publie, 404);
        $rencontre->setRelation('tournoi', $tournoi)->load(['equipeDomicile.club', 'equipeExterieur.club', 'poule', 'buts.joueur', 'cartons.joueur']);
        $joue = $rencontre->statut->aCommence() && $rencontre->score() !== null;

        return view('organisation.match', [
            'tournoiDeLaPage' => $tournoi,
            'annonces' => Annonce::pour($organisationCourante->get(), 'tournoi', $tournoi),
            'organisation' => $organisationCourante->get(),
            'tournoi' => $tournoi,
            'match' => $rencontre,
            'joue' => $joue,
            'enDirect' => $rencontre->statut === StatutRencontre::EnCours,
            'buteurs' => $joue ? ResumeMatch::buteurs($rencontre) : [],
            'partage' => $organisationCourante->get()->aLaFonction(Fonction::PartageWhatsapp),
        ]);
    }

    public function tournoi(OrganisationCourante $organisationCourante, Tournoi $tournoi): View
    {
        abort_unless($tournoi->statut->estPublic() && $organisationCourante->get()->aLaFonction(Fonction::Classements), 404);

        return view('organisation.statistiques-tournoi', [
            'tournoiDeLaPage' => $tournoi,
            'annonces' => Annonce::pour($organisationCourante->get(), 'tournoi', $tournoi),
            'organisation' => $organisationCourante->get(),
            'tournoi' => $tournoi,
            ...StatistiquesTournoi::de($tournoi),
        ]);
    }

    /**
     * Chercher un joueur, une équipe, un président ou un entraîneur des tournois publics de l'organisation.
     */
    public function recherche(OrganisationCourante $organisationCourante, Request $request): View
    {
        abort_unless($organisationCourante->get()->aLaFonction(Fonction::Palmares), 404);
        $onglet = $request->string('voir')->toString();
        $onglet = isset(self::ONGLETS[$onglet]) ? $onglet : 'joueurs';
        $recherche = trim($request->string('q')->limit(80, '')->toString());
        ['modele' => $modele, 'colonnes' => $colonnes] = self::ONGLETS[$onglet];

        $equipes = Equipe::query()->where('statut', StatutEquipe::Inscrite)->whereHas('tournoi', fn (Builder $query) => $query->publics());
        $ids = match ($onglet) {
            'joueurs' => Joueur::query()->where('inconnu', false)->whereIn('equipe_id', $equipes->select('id'))->whereNotNull('sportif_id')->select('sportif_id'),
            'equipes' => $equipes->whereNotNull('club_id')->select('club_id'),
            'presidents' => $equipes->whereNotNull('president_id')->select('president_id'),
            'entraineurs' => $equipes->whereNotNull('entraineur_id')->select('entraineur_id'),
        };

        $resultats = $modele::query()->whereIn('id', $ids);

        foreach (preg_split('/\s+/', $recherche, flags: PREG_SPLIT_NO_EMPTY) as $mot) {
            $resultats->whereAny($colonnes, 'like', '%'.addcslashes($mot, '%_\\').'%');
        }

        foreach ($colonnes as $colonne) {
            $resultats->orderBy($colonne);
        }

        return view('organisation.statistiques', [
            'organisation' => $organisationCourante->get(),
            'onglets' => self::ONGLETS,
            'onglet' => $onglet,
            'recherche' => $recherche,
            'resultats' => $resultats->paginate(60)->withQueryString()->through(fn (Sportif|Club|User|Entraineur $fiche): array => [
                'nom' => match (true) {
                    $fiche instanceof Sportif => $fiche->nomComplet(),
                    $fiche instanceof User => $fiche->name,
                    default => $fiche->nom,
                },
                'lien' => self::ONGLETS[$onglet]['adresse'].($fiche instanceof User ? $fiche->ulid : $fiche->slug),
            ]),
        ]);
    }
}
