<?php

namespace App\Support\Tournois;

use App\Models\Equipe;
use App\Models\Poule;

/**
 * Classement d'une poule, calculé à la demande à partir des matchs (repris de Mondialito Sports :
 * ClassementService) : points, puis les critères de la phase de groupes. Chaque place est expliquée par rapport
 * à l'équipe suivante (« Devant X : … » ou « À égalité parfaite avec X »).
 */
final class Classement
{
    /**
     * @return list<array{rang: int, equipe: Equipe, joues: int, victoires: int, nuls: int, defaites: int, points: int, buts_marques: int, buts_encaisses: int, difference_buts: int, cartons_jaunes: int, cartons_rouges: int, fair_play: int, explication: ?string}>
     */
    public static function dePoule(Poule $poule): array
    {
        $tournoi = $poule->tournoi;
        $equipes = $poule->equipes()->get()->keyBy('id');
        $ids = $equipes->keys()->map(fn ($id): int => (int) $id)->all();
        $rencontres = $poule->rencontres()->comptes()->get()->each->setRelation('tournoi', $tournoi);

        $stats = new Statistiques($rencontres, $ids);
        $criteres = Regles::pour($tournoi, Regles::cles('groupes'))['criteres'];
        $resultat = (new Departage($tournoi, $stats))->classer($ids, $criteres, parPoints: true);

        $lignes = [];

        foreach ($resultat['ordre'] as $i => $id) {
            $suivant = $resultat['ordre'][$i + 1] ?? null;
            $explication = null;

            if ($suivant !== null && $rencontres->isNotEmpty()) {
                $explication = isset($resultat['raisons'][$id.'-'.$suivant])
                    ? 'Devant '.$equipes[$suivant]->nom.' : '.$resultat['raisons'][$id.'-'.$suivant]
                    : 'À égalité parfaite avec '.$equipes[$suivant]->nom;
            }

            $lignes[] = ['rang' => $i + 1, 'equipe' => $equipes[$id], ...array_intersect_key($stats->equipes[$id], array_flip([
                'joues', 'victoires', 'nuls', 'defaites', 'points', 'buts_marques', 'buts_encaisses', 'difference_buts',
                'cartons_jaunes', 'cartons_rouges', 'fair_play',
            ])), 'explication' => $explication];
        }

        return $lignes;
    }
}
