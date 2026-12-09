<?php

namespace App\Http\Controllers;

use App\Enums\StatutTournoi;
use App\Models\Tournoi;
use App\Support\OrganisationCourante;
use Illuminate\Contracts\View\View;

/**
 * Pages publiques d'une organisation, servies sur son sous-domaine.
 */
class EspacePublicController extends Controller
{
    public function accueil(OrganisationCourante $organisationCourante): View
    {
        $tournois = Tournoi::query()
            ->publics()
            ->orderByRaw('case statut when ? then 0 when ? then 1 else 2 end', [StatutTournoi::EnCours->value, StatutTournoi::Ouvert->value])
            ->orderByDesc('date_debut')
            ->get();

        return view('organisation.accueil', [
            'organisation' => $organisationCourante->get(),
            'tournois' => $tournois,
        ]);
    }

    public function tournoi(OrganisationCourante $organisationCourante, Tournoi $tournoi): View
    {
        abort_unless($tournoi->statut->estPublic(), 404);

        return view('organisation.tournoi', [
            'organisation' => $organisationCourante->get(),
            'tournoi' => $tournoi,
        ]);
    }
}
