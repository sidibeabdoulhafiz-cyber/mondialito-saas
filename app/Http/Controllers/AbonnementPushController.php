<?php

namespace App\Http\Controllers;

use App\Enums\Fonction;
use App\Models\AbonnementPush;
use App\Models\Tournoi;
use App\Support\OrganisationCourante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Abonnement d'un navigateur aux alertes de l'organisation (repris de Mondialito Sports), appelé par le script du
 * site : sujets choisis, suivi d'un tournoi, désabonnement.
 */
class AbonnementPushController extends Controller
{
    /**
     * À chaque appel : Laravel garde le contrôleur d'une requête à l'autre.
     */
    private function verifierLaFonction(): void
    {
        abort_unless(app(OrganisationCourante::class)->get()?->aLaFonction(Fonction::Notifications) ?? false, 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function cles(string $prefixe = ''): array
    {
        return [
            $prefixe.'endpoint' => ['required', 'string', 'max:2000', 'url:https'],
            $prefixe.'keys.p256dh' => ['required', 'string', 'max:255'],
            $prefixe.'keys.auth' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function nouvelAbonnement(Request $request, array $donnees, array $themes): AbonnementPush
    {
        $abonnement = AbonnementPush::parEndpoint($donnees['endpoint']) ?? new AbonnementPush;
        $abonnement->forceFill([
            'endpoint' => $donnees['endpoint'],
            'endpoint_hash' => AbonnementPush::hacher($donnees['endpoint']),
            'cle_p256dh' => $donnees['keys']['p256dh'],
            'cle_auth' => $donnees['keys']['auth'],
            'encodage' => $donnees['encodage'] ?? 'aes128gcm',
            'themes' => $themes,
            'navigateur' => AbonnementPush::decrireNavigateur($request->userAgent()),
            'user_id' => $request->user()?->id ?? $abonnement->user_id,
            'echecs' => 0,
        ])->save();

        return $abonnement;
    }

    public function enregistrer(Request $request): JsonResponse
    {
        $this->verifierLaFonction();
        $donnees = $request->validate($this->cles() + [
            'encodage' => ['nullable', Rule::in(['aes128gcm', 'aesgcm'])],
            'themes' => ['required', 'array', 'min:1'],
            'themes.*' => [Rule::in(array_keys(AbonnementPush::THEMES))],
        ], [
            'themes.required' => 'Choisissez au moins un sujet.',
            'themes.min' => 'Choisissez au moins un sujet.',
            'endpoint.url' => 'Adresse d’abonnement invalide.',
        ]);

        $nouveau = AbonnementPush::parEndpoint($donnees['endpoint']) === null;
        $abonnement = $this->nouvelAbonnement($request, $donnees, array_values(array_unique($donnees['themes'])));

        return response()->json(['ok' => true, 'themes' => $abonnement->themes], $nouveau ? 201 : 200);
    }

    /**
     * État d'un abonnement (pour réafficher les sujets choisis).
     */
    public function etat(Request $request): JsonResponse
    {
        $this->verifierLaFonction();
        $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        $abonnement = AbonnementPush::parEndpoint($request->string('endpoint'));

        // Un navigateur qui ne fait que suivre des tournois n'est pas abonné aux sujets généraux.
        return response()->json(['abonne' => $abonnement !== null && ! empty($abonnement->themes), 'themes' => $abonnement?->themes ?? []]);
    }

    public function supprimer(Request $request): JsonResponse
    {
        $this->verifierLaFonction();
        $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        $abonnement = AbonnementPush::parEndpoint($request->string('endpoint'));

        // S'il suit encore des tournois, on garde l'abonnement pour ces alertes-là.
        if ($abonnement && $abonnement->tournoisSuivis()->exists()) {
            $abonnement->forceFill(['themes' => []])->save();

            return response()->json(['ok' => true, 'garde' => true]);
        }

        $abonnement?->delete();

        return response()->json(['ok' => true, 'garde' => false]);
    }

    /**
     * Suivre (ou ne plus suivre) un tournoi : buts, cartons, coup d'envoi et fin des matchs. Sans abonnement, il est
     * créé sans sujet général.
     */
    public function suivre(Request $request): JsonResponse
    {
        $this->verifierLaFonction();
        $donnees = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'url:https'],
            'keys.p256dh' => ['required_if:suivre,true', 'nullable', 'string', 'max:255'],
            'keys.auth' => ['required_if:suivre,true', 'nullable', 'string', 'max:255'],
            'encodage' => ['nullable', Rule::in(['aes128gcm', 'aesgcm'])],
            'tournoi_id' => ['required', 'integer'],
            'suivre' => ['required', 'boolean'],
        ]);

        $tournoi = Tournoi::query()->findOrFail($donnees['tournoi_id']);
        abort_unless($tournoi->statut->estPublic(), 404);
        $abonnement = AbonnementPush::parEndpoint($donnees['endpoint']);

        if (! $donnees['suivre']) {
            $abonnement?->tournoisSuivis()->detach($tournoi->id);

            return response()->json(['suit' => false]);
        }

        $abonnement ??= $this->nouvelAbonnement($request, $donnees, []);
        $abonnement->tournoisSuivis()->syncWithoutDetaching([$tournoi->id]);

        return response()->json(['suit' => true]);
    }

    public function etatSuivi(Request $request): JsonResponse
    {
        $this->verifierLaFonction();
        $donnees = $request->validate(['endpoint' => ['required', 'string', 'max:2000'], 'tournoi_id' => ['required', 'integer']]);
        $abonnement = AbonnementPush::parEndpoint($donnees['endpoint']);

        return response()->json(['suit' => (bool) $abonnement?->tournoisSuivis()->whereKey($donnees['tournoi_id'])->exists()]);
    }

    /**
     * Le navigateur a changé l'adresse de l'abonnement : on reporte les sujets et le compte.
     */
    public function renouveler(Request $request): JsonResponse
    {
        $this->verifierLaFonction();
        $donnees = $request->validate(['ancien' => ['required', 'string', 'max:2000']] + $this->cles('nouveau.'));
        $ancien = AbonnementPush::parEndpoint($donnees['ancien']);
        abort_unless($ancien !== null, 404);

        AbonnementPush::query()->where('endpoint_hash', AbonnementPush::hacher($donnees['nouveau']['endpoint']))->whereKeyNot($ancien->id)->delete();
        $ancien->forceFill([
            'endpoint' => $donnees['nouveau']['endpoint'],
            'endpoint_hash' => AbonnementPush::hacher($donnees['nouveau']['endpoint']),
            'cle_p256dh' => $donnees['nouveau']['keys']['p256dh'],
            'cle_auth' => $donnees['nouveau']['keys']['auth'],
            'echecs' => 0,
        ])->save();

        return response()->json(['ok' => true]);
    }
}
