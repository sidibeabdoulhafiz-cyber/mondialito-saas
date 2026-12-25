<?php

namespace App\Http\Controllers;

use App\Models\VerificationIdentite;
use App\Support\OrganisationCourante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photo d'une pièce d'identité à vérifier, rangée hors du dossier public.
 */
class PieceIdentiteController extends Controller
{
    public function __invoke(Request $request, int $verification, string $face, OrganisationCourante $courante): StreamedResponse|RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('filament.plateforme.auth.login'));
        }

        // Double authentification exigée, comme dans la console.
        abort_unless($user->estSuperAdmin() && filled($user->getAppAuthenticationSecret()), 403);
        $photo = $courante->sansFiltre(fn (): ?string => VerificationIdentite::query()->findOrFail($verification)->{$face});
        abort_unless($photo && Storage::disk('local')->exists($photo), 404);

        return Storage::disk('local')->response($photo, null, ['Cache-Control' => 'private, no-store']);
    }
}
