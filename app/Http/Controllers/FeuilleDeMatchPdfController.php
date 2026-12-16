<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\Rencontre;
use App\Support\OrganisationCourante;
use App\Support\Tournois\FeuilleDeMatchPdf;
use App\Support\Tournois\Resultats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Feuille de match imprimable (PDF) : propriétaire, administrateurs et gestionnaires de match de l'organisation
 * (repris de Mondialito Sports : route gestion.match.pdf).
 */
class FeuilleDeMatchPdfController extends Controller
{
    public function __invoke(Request $request, Organisation $organisation, string $rencontre, OrganisationCourante $organisationCourante): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        return $organisationCourante->pour($organisation, function () use ($request, $rencontre): Response {
            $match = Rencontre::query()->where('ulid', $rencontre)->firstOrFail();
            abort_unless(Resultats::peutGerer($request->user(), $match), 403);

            $contenu = FeuilleDeMatchPdf::pdf($match);
            abort_unless($contenu !== null, 503, 'La création du PDF est indisponible sur ce serveur (extension GD).');

            return response($contenu, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => ($request->boolean('telecharger') ? 'attachment' : 'inline').'; filename="'.FeuilleDeMatchPdf::nomFichier($match).'.pdf"',
                'Cache-Control' => 'private, no-store',
            ]);
        });
    }
}
