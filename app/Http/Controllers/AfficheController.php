<?php

namespace App\Http\Controllers;

use App\Enums\TypeAffiche;
use App\Models\Affiche;
use App\Models\Conception;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Support\Affiches\Studio;
use App\Support\OrganisationCourante;
use App\Support\Organisations\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Affiches du studio et visuels livrés par la plateforme : pour les responsables de l'organisation seulement.
 */
class AfficheController extends Controller
{
    public function __construct(private readonly OrganisationCourante $courante) {}

    public function affiche(Request $request, Organisation $organisation, string $affiche, string $format): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        abort_unless(Staff::peutGerer($request->user(), $organisation), 403);

        return $this->courante->pour($organisation, function () use ($request, $organisation, $affiche, $format): Response {
            $affiche = Affiche::query()->where('ulid', $affiche)->firstOrFail();
            $nom = Str::slug($affiche->type->libelle().' '.$affiche->tournoi->nom).'-'.$format;
            $disposition = $request->boolean('telecharger') ? 'attachment' : 'inline';

            if ($format === 'impression') {
                abort_unless(Studio::peutImprimer($organisation), 403);
                $pdf = Studio::pdf($affiche) ?? abort(503);

                return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition.'; filename="'.$nom.'.pdf"', 'Cache-Control' => 'private, no-store']);
            }

            abort_unless(isset(Studio::LIBELLES[$format]), 404);
            $image = Studio::image($affiche, $format) ?? abort(503);

            return response()->file($image, ['Content-Disposition' => $disposition.'; filename="'.$nom.'.jpg"', 'Cache-Control' => 'private, max-age=300']);
        });
    }

    /**
     * Aperçu d'un modèle, avec ce que l'organisateur a déjà choisi ou avec un exemple.
     */
    public function apercu(Request $request, Organisation $organisation, int $modele, TypeAffiche $type): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        abort_unless(Staff::peutGerer($request->user(), $organisation), 403);

        return $this->courante->pour($organisation, function () use ($request, $organisation, $modele, $type): Response {
            $modele = ModeleAffiche::proposes($type)->firstWhere('id', $modele) ?? abort(404);
            $image = Studio::apercu($organisation, $modele, $type, $request->string('brouillon')->toString() ?: null) ?? abort(503);

            return response($image, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=600']);
        });
    }

    public function conception(Request $request, Organisation $organisation, int $conception): Response|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.organisateur.auth.login'));
        }

        abort_unless($request->user()->estSuperAdmin() || Staff::peutGerer($request->user(), $organisation), 403);
        $fichier = $this->courante->pour($organisation, fn (): ?string => Conception::query()->findOrFail($conception)->fichier);
        abort_unless($fichier && Storage::disk('local')->exists($fichier), 404);

        return Storage::disk('local')->download($fichier, 'visuel-'.$conception.'.'.pathinfo($fichier, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store']);
    }
}
