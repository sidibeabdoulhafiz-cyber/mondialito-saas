<?php

namespace App\Http\Controllers;

use App\Filament\Plateforme\Resources\Organisations\OrganisationResource;
use App\Support\Organisations\Assistance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Fin de l'assistance : le super administrateur sort de l'espace de l'organisation et revient à sa fiche.
 */
class QuitterAssistanceController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->estSuperAdmin(), 403);

        $organisation = Assistance::organisation($request->user());
        Assistance::quitter();

        return redirect()->to($organisation
            ? OrganisationResource::getUrl('voir', ['record' => $organisation], panel: 'plateforme')
            : OrganisationResource::getUrl(panel: 'plateforme'));
    }
}
