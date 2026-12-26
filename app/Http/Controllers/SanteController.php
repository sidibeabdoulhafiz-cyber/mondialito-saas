<?php

namespace App\Http\Controllers;

use App\Support\Exploitation\Surveillance;
use App\Support\Exploitation\Version;
use Illuminate\Http\JsonResponse;

/**
 * Page de santé, lue par la mise en ligne et par un service de surveillance extérieur (le seul à voir un serveur
 * éteint). Publique, donc sans détail : la console les montre.
 */
class SanteController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $vitaux = array_intersect_key(Surveillance::controler(), array_flip(Surveillance::VITAUX));
        $ok = ! in_array(false, array_column($vitaux, 'ok'), true);
        $passage = Surveillance::dernierPassage();

        return response()->json([
            'etat' => $ok ? 'ok' : 'panne',
            'version' => Version::code(),
            'manifeste' => Version::manifeste(),
            // Faux : les tâches programmées ne tournent plus (rappels, paiements, sauvegardes).
            'taches_programmees' => $passage !== null && $passage->gt(now()->subMinutes(5)),
        ], $ok ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}
