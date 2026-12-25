<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\Paiement;
use App\Support\OrganisationCourante;
use App\Support\Organisations\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reçu Wave d'un client (repris de Mondialito Sports : CaptureController), rangé hors du dossier public.
 */
class RecuWaveController extends Controller
{
    public function __invoke(Request $request, Organisation $organisation, string $reference, OrganisationCourante $courante): StreamedResponse|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        abort_unless(Staff::peutGerer($request->user(), $organisation), 403);
        $capture = $courante->pour($organisation, fn (): ?string => Paiement::query()->where('reference', $reference)->firstOrFail()->capture);
        abort_unless($capture && Storage::disk('local')->exists($capture), 404);

        return Storage::disk('local')->response($capture, null, ['Cache-Control' => 'private, no-store']);
    }
}
