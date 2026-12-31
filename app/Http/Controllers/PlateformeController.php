<?php

namespace App\Http\Controllers;

use App\Models\OffrePartenaire;
use App\Support\PagesOrganisateur;
use Illuminate\Contracts\View\View;

/**
 * Pages publiques de la plateforme : présentation aux organisateurs et partenaires.
 */
class PlateformeController extends Controller
{
    public function organiser(): View
    {
        return view('plateforme.organiser', ['pages' => PagesOrganisateur::toutes()]);
    }

    public function sujet(string $sujet): View
    {
        $pages = PagesOrganisateur::toutes();
        abort_unless(isset($pages[$sujet]), 404);

        return view('plateforme.sujet', ['sujet' => $sujet, 'page' => $pages[$sujet], 'autres' => array_diff_key($pages, [$sujet => true])]);
    }

    public function partenaires(): View
    {
        $offres = OffrePartenaire::query()->enCours()->where('sur_le_site', true)->get();
        abort_if($offres->isEmpty(), 404);

        return view('plateforme.partenaires', ['offres' => $offres]);
    }
}
