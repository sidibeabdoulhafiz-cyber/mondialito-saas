<?php

namespace App\Http\Controllers;

use App\Models\Facture;
use App\Support\Facturation\Facturation;
use App\Support\OrganisationCourante;
use App\Support\Paiements\LienWave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Facture d'un organisateur, à lire, imprimer et payer. Elle s'ouvre même quand sa gestion est suspendue : c'est là
 * qu'il règle pour la rouvrir.
 */
class FactureController extends Controller
{
    public function __construct(private OrganisationCourante $organisationCourante) {}

    public function voir(Request $request, string $ulid): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        $facture = $this->facture($request, $ulid);
        $lien = (string) config('facturation.wave_lien');

        return response()->view('plateforme.facture', [
            'facture' => $facture,
            'lignes' => $this->organisationCourante->pour($facture->organisation, fn () => $facture->lignes()->get()),
            'lienWave' => LienWave::estAccepte($lien) ? LienWave::avecMontant($lien, $facture->total) : null,
            'peutDeclarer' => $facture->statut === 'a_payer' && $facture->declaree_at === null && Facturation::peutPayer($request->user(), $facture->organisation),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function declarer(Request $request, string $ulid): RedirectResponse
    {
        abort_unless($request->user() !== null, 403);
        $donnees = $request->validate(['transaction' => ['required', 'string', 'max:64']], ['transaction.required' => 'Recopiez le numéro de transaction indiqué sur votre reçu.']);
        Facturation::declarer($this->facture($request, $ulid), $request->user(), $donnees['transaction']);

        return redirect()->route('facture', $ulid)->with('succes', 'Merci. Nous vérifions votre paiement et vous prévenons par e-mail.');
    }

    private function facture(Request $request, string $ulid): Facture
    {
        $facture = $this->organisationCourante->sansFiltre(fn (): Facture => Facture::query()->with('organisation')->where('ulid', $ulid)->firstOrFail());
        abort_unless($request->user()->estSuperAdmin() || Facturation::peutPayer($request->user(), $facture->organisation), 404);

        return $facture;
    }
}
