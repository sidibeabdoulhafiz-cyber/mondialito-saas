<?php

namespace App\Support\Tournois;

use App\Enums\StatutEquipe;
use App\Enums\StatutTournoi;
use App\Models\Circuit;
use App\Models\Equipe;
use App\Models\Tournoi;
use App\Support\Equipes\Effectif;
use Illuminate\Support\Collection;

/**
 * Classement général d'un circuit, calculé à la demande sur les tournois terminés. Une équipe se retrouve d'un tournoi
 * à l'autre par son club, sinon par son nom. Égalité de points : plus de titres, puis le nom.
 */
final class ClassementCircuit
{
    /**
     * @return Collection<int, array{rang: int, nom: string, points: int, titres: int, tournois: int}>
     */
    public static function de(Circuit $circuit): Collection
    {
        $lignes = [];

        foreach ($circuit->tournois()->where('statut', StatutTournoi::Termine)->get() as $tournoi) {
            $places = self::places($tournoi);

            foreach ($tournoi->equipes()->whereIn('id', array_keys($places))->get() as $equipe) {
                $cle = $equipe->club_id ? 'club-'.$equipe->club_id : 'nom-'.Effectif::normaliser($equipe->nom);
                $place = $places[$equipe->id];
                $ligne = $lignes[$cle] ?? ['nom' => $equipe->nom, 'points' => 0, 'titres' => 0, 'tournois' => 0];
                $ligne['points'] += (int) ($circuit->bareme[$place] ?? 0);
                $ligne['titres'] += $place === 'champion' ? 1 : 0;
                $ligne['tournois']++;
                $lignes[$cle] = $ligne;
            }
        }

        $rang = 0;
        $precedente = null;

        return collect($lignes)->sortBy([['points', 'desc'], ['titres', 'desc'], ['nom', 'asc']])->values()
            ->map(function (array $ligne, int $i) use (&$rang, &$precedente): array {
                // Même rang pour une égalité parfaite.
                if ($precedente !== [$ligne['points'], $ligne['titres']]) {
                    $rang = $i + 1;
                    $precedente = [$ligne['points'], $ligne['titres']];
                }

                return ['rang' => $rang, ...$ligne];
            });
    }

    /**
     * Meilleure place de chaque équipe d'un tournoi terminé.
     *
     * @return array<int, string>
     */
    public static function places(Tournoi $tournoi): array
    {
        $places = Equipe::query()->where('tournoi_id', $tournoi->id)->where('statut', StatutEquipe::Inscrite)->pluck('id')
            ->mapWithKeys(fn (int $id): array => [$id => 'participation'])->all();
        $noter = function (?int $equipe, string $place) use (&$places): void {
            if ($equipe !== null && isset($places[$equipe])) {
                $places[$equipe] = $place;
            }
        };

        foreach (PhaseFinale::tours($tournoi, publiesSeulement: true) as $matchs) {
            $tour = $matchs->where('est_petite_finale', false);
            $place = [1 => 'finaliste', 2 => 'demi', 4 => 'quart'][$tour->count()] ?? null;

            if ($place !== null) {
                $tour->each(fn ($match) => $noter($match->perdantId(), $place));
            }

            $matchs->where('est_petite_finale', true)->each(fn ($match) => $noter($match->vainqueurId(), 'troisieme'));
        }

        $noter($tournoi->champion_id, 'champion');

        return $places;
    }
}
