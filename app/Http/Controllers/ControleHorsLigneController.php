<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Support\Billetterie\ControleHorsLigne;
use App\Support\OrganisationCourante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;

/**
 * Contrôle des billets sans connexion : la page gardée par le téléphone, la liste signée et l'envoi des entrées.
 */
class ControleHorsLigneController extends Controller
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function page(Request $request, Organisation $organisation): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        abort_unless(ControleHorsLigne::estPermis($organisation, $request->user()), 403);

        return response()->view('billets.controle-hors-ligne', [
            'organisation' => $organisation,
            'agent' => $request->user(),
            'module' => rescue(fn (): string => Vite::asset('resources/js/controle-hors-ligne.js'), null, false),
            'fichiers' => $this->fichiersDuModule(),
        ])->header('Cache-Control', 'no-cache, private');
    }

    public function liste(Request $request, Organisation $organisation): JsonResponse
    {
        abort_unless($request->user() !== null, 401);
        abort_unless(ControleHorsLigne::estPermis($organisation, $request->user()), 403);

        return $this->organisationCourante->pour($organisation, fn (): JsonResponse => response()
            ->json(ControleHorsLigne::liste($organisation, $request->user()))->header('Cache-Control', 'no-store, private'));
    }

    public function entrees(Request $request, Organisation $organisation): JsonResponse
    {
        abort_unless($request->user() !== null, 401);
        abort_unless(ControleHorsLigne::estPermis($organisation, $request->user()), 403);
        $donnees = $request->validate([
            'emise_at' => ['required', 'integer'],
            'signature' => ['required', 'string', 'size:64'],
            'entrees' => ['required', 'array', 'max:100'],
            'entrees.*.numero' => ['required', 'string', 'max:20'],
            'entrees.*.a' => ['required', 'integer', 'min:0'],
            'entrees.*.hors_ligne' => ['required', 'boolean'],
        ]);
        abort_unless(ControleHorsLigne::signatureValide($organisation, $request->user(), (int) $donnees['emise_at'], $donnees['signature']), 422, 'Liste de billets non reconnue ou trop ancienne.');

        return $this->organisationCourante->pour($organisation, fn (): JsonResponse => response()->json(['resultats' => array_map(
            fn (array $entree): array => ControleHorsLigne::enregistrer(['numero' => $entree['numero'], 'a' => (int) $entree['a'], 'hors_ligne' => (bool) $entree['hors_ligne']], $request->user(), (int) $donnees['emise_at']),
            array_values($donnees['entrees']),
        )]));
    }

    /**
     * Scripts que le téléphone garde pour ouvrir la page et la caméra sans réseau.
     *
     * @return list<string>
     */
    private function fichiersDuModule(): array
    {
        $manifeste = is_file(public_path('build/manifest.json')) ? json_decode((string) file_get_contents(public_path('build/manifest.json')), true) : [];
        $aVoir = ['resources/js/controle-hors-ligne.js'];
        $vus = [];

        while ($cle = array_shift($aVoir)) {
            if (isset($vus[$cle]) || ! isset($manifeste[$cle])) {
                continue;
            }

            $vus[$cle] = asset('build/'.$manifeste[$cle]['file']);
            array_push($aVoir, ...($manifeste[$cle]['imports'] ?? []), ...($manifeste[$cle]['dynamicImports'] ?? []));
        }

        return array_values($vus);
    }
}
