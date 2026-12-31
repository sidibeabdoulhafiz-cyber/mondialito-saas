<?php

namespace App\Http\Controllers;

use App\Enums\StatutOrganisation;
use App\Enums\StatutTournoi;
use App\Models\CodePromo;
use App\Models\Forfait;
use App\Models\OffrePartenaire;
use App\Models\Tournoi;
use App\Support\OrganisationCourante;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Accueil de la plateforme : annuaire public des tournois de toutes les organisations (cahier des charges). Ni
 * brouillon, ni tournoi annulé, ni organisation en attente, suspendue ou sortie de l'annuaire.
 */
class AnnuaireController extends Controller
{
    private const ETATS = ['ouverts' => StatutTournoi::Ouvert, 'en-cours' => StatutTournoi::EnCours, 'termines' => StatutTournoi::Termine];

    public function __invoke(Request $request, OrganisationCourante $organisationCourante): View
    {
        $recherche = trim($request->string('q')->limit(80, '')->toString());
        $etat = self::ETATS[$request->string('etat')->toString()] ?? null;

        $tournois = $organisationCourante->sansFiltre(fn () => Tournoi::query()->publics()
            ->whereHas('organisation', fn (Builder $query) => $query->where('statut', StatutOrganisation::Active)->where('dans_annuaire', true)
                ->where(fn (Builder $query) => $query->whereNull('fonctions_forcees->page-publique')->orWhere('fonctions_forcees->page-publique', true)))
            ->when($etat, fn (Builder $query) => $query->where('statut', $etat))
            ->when($recherche !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('nom', '%'.$recherche.'%')->orWhereLike('lieu', '%'.$recherche.'%')
                ->orWhereHas('organisation', fn (Builder $query) => $query->whereLike('nom', '%'.$recherche.'%')->orWhereLike('ville', '%'.$recherche.'%'))))
            ->with('organisation')
            ->orderByRaw('case statut when ? then 0 when ? then 1 else 2 end', [StatutTournoi::EnCours->value, StatutTournoi::Ouvert->value])
            ->orderByDesc('date_debut')->orderByDesc('id')
            ->paginate(20)->withQueryString());

        return view('plateforme.annuaire', ['tournois' => $tournois, 'recherche' => $recherche, 'etat' => $request->string('etat')->toString(),
            'promotion' => CodePromo::annonces()->first(),
            'partenaires' => OffrePartenaire::query()->enCours()->where('sur_le_site', true)->limit(24)->get()->unique('partenaire'),
            'forfaits' => Forfait::query()->where('est_visible', true)->orderBy('ordre')->get()]);
    }
}
