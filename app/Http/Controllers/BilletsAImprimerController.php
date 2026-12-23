<?php

namespace App\Http\Controllers;

use App\Models\Billet;
use App\Models\CommandeBillet;
use App\Models\Organisation;
use App\Support\OrganisationCourante;
use App\Support\QrPng;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Billets valides d'une commande, un par page A4 (repris de Mondialito Sports 7175432). C'est aussi l'écran à présenter
 * à l'entrée.
 */
class BilletsAImprimerController extends Controller
{
    public function __invoke(Request $request, OrganisationCourante $organisationCourante, Organisation $organisation, string $commande): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.equipe.auth.login'));
        }

        return $organisationCourante->pour($organisation, function () use ($request, $organisation, $commande): Response {
            $laCommande = CommandeBillet::query()->where('ulid', $commande)->where('user_id', $request->user()->id)->firstOrFail();
            $billets = $laCommande->billets()->where('statut', 'valide')->orderBy('id')->get()->each->setRelation('organisation', $organisation);

            return response()->view('billets.imprimer', [
                'organisation' => $organisation,
                'offre' => $laCommande->offre()->with(['tournoi', 'rencontre.equipeDomicile', 'rencontre.equipeExterieur'])->first(),
                'billets' => $billets,
                'qrs' => $billets->mapWithKeys(fn (Billet $billet): array => [$billet->id => QrPng::donnees($billet->lienControle())]),
            ])->header('Cache-Control', 'no-store, private');
        });
    }
}
