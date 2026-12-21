<?php

namespace App\Http\Controllers;

use App\Models\HistoriqueContact;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\OrganisationCourante;
use App\Support\Tournois\FeuilleDeMatchPdf;
use App\Support\Tournois\FicheACocherPdf;
use App\Support\Tournois\ListeEquipesPdf;
use App\Support\Tournois\Resultats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents imprimables d'un match, et liste des équipes d'un tournoi. Match : feuille de match (3 pages) et fiche à cocher (1 page). Propriétaire,
 * administrateurs et gestionnaires de match de l'organisation (repris de Mondialito Sports : routes
 * gestion.match.pdf et gestion.match.fiche).
 */
class FeuilleDeMatchPdfController extends Controller
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function feuille(Request $request, Organisation $organisation, string $rencontre): Response|RedirectResponse
    {
        return $this->document($request, $organisation, $rencontre, fn (Rencontre $match): array => [
            FeuilleDeMatchPdf::pdf($match), FeuilleDeMatchPdf::nomFichier($match),
        ]);
    }

    public function fiche(Request $request, Organisation $organisation, string $rencontre, FicheACocherPdf $fiche): Response|RedirectResponse
    {
        return $this->document($request, $organisation, $rencontre, fn (Rencontre $match): array => [
            ($fiche->generer($match, $request->user()->id) ?? [null])[0], $fiche->nomFichier($match),
        ]);
    }

    /**
     * Liste des équipes inscrites d'un tournoi (reprise de Mondialito Sports : ListeEquipesPdf), pour le staff.
     */
    public function equipes(Request $request, Organisation $organisation, string $tournoi, ListeEquipesPdf $liste): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        return $this->organisationCourante->pour($organisation, function () use ($request, $tournoi, $liste): Response {
            $leTournoi = Tournoi::query()->where('ulid', $tournoi)->firstOrFail();
            abort_unless($request->user()->can('view', $leTournoi), 403);

            return $this->reponse($request, $liste->pdf($leTournoi), $liste->nomFichier($leTournoi));
        });
    }

    /**
     * Pièce jointe d'une réponse au formulaire de contact (reprise de Mondialito Sports), pour le staff.
     */
    public function pieceContact(Request $request, Organisation $organisation, int $historique): StreamedResponse|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        abort_unless($organisation->roleDe($request->user())?->estStaff() ?? false, 403);

        return $this->organisationCourante->pour($organisation, function () use ($historique): StreamedResponse {
            $etape = HistoriqueContact::query()->findOrFail($historique);
            abort_unless($etape->piece_jointe && Storage::disk('local')->exists($etape->piece_jointe), 404);

            return Storage::disk('local')->download($etape->piece_jointe, $etape->piece_jointe_nom ?: basename($etape->piece_jointe));
        });
    }

    /**
     * @param  callable(Rencontre): array{0: ?string, 1: string}  $generer
     */
    private function document(Request $request, Organisation $organisation, string $rencontre, callable $generer): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        return $this->organisationCourante->pour($organisation, function () use ($request, $rencontre, $generer): Response {
            $match = Rencontre::query()->where('ulid', $rencontre)->firstOrFail();
            abort_unless(Resultats::peutGerer($request->user(), $match), 403);

            [$contenu, $nomFichier] = $generer($match);

            return $this->reponse($request, $contenu, $nomFichier);
        });
    }

    private function reponse(Request $request, ?string $contenu, string $nomFichier): Response
    {
        abort_unless($contenu !== null, 503, 'La création du PDF est indisponible sur ce serveur (extension GD).');

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('telecharger') ? 'attachment' : 'inline').'; filename="'.$nomFichier.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
