<?php

namespace App\Support\Tournois;

use App\Enums\SystemeCroisement;

/**
 * Duels du premier tour du tableau final selon le système d'affrontement du tournoi.
 * Repris de Mondialito Sports (App\Services\SystemesCroisement).
 *
 * Travaille sur des « places » abstraites, pour servir à la fois aux vrais qualifiés et au schéma du tournoi
 * (« 1er A », « 2e B », « Repêché 1 ») :
 *   ['id' => identifiant, 'poule' => clé de poule ou null, 'ordrePoule' => 0, 1, 2…, 'rang' => rang dans la poule, 'cle' => [points, diff, buts]]
 *
 * Les duels sont rendus dans l'ordre du tableau : les vainqueurs des duels 1 et 2 se rencontrent ensuite, puis 3 et 4…
 * Sauf en mode libre ou défini, deux équipes de la même poule ne s'affrontent jamais au premier tour (quand c'est possible).
 */
final class SystemesCroisement
{
    /**
     * @param  list<array{id: mixed, poule: mixed, ordrePoule: int, rang: int, cle: array<int, float|int>}>  $places
     * @return list<array{0: mixed, 1: mixed}> duels [id, id] dans l'ordre du tableau
     */
    public function paires(SystemeCroisement $systeme, array $places, ?int $graine = null): array
    {
        if (count($places) < 2 || in_array($systeme, [SystemeCroisement::Libre, SystemeCroisement::Personnalise], true)) {
            return [];
        }

        if ($graine !== null) {
            mt_srand($graine);
        }

        $duels = match ($systeme) {
            SystemeCroisement::Rotation => $this->parPoules($places, fn (int $i, int $k): array => [[$i, ($i + 1) % $k]], false),
            SystemeCroisement::Jumelees => $this->parPoules($places, fn (int $i, int $k): array => $i % 2 === 0 && $i + 1 < $k ? [[$i, $i + 1], [$i + 1, $i]] : [], true),
            SystemeCroisement::Miroir => $this->parPoules($places, fn (int $i, int $k): array => $i < intdiv($k, 2) ? [[$i, $k - 1 - $i], [$k - 1 - $i, $i]] : [], true),
            SystemeCroisement::Classement => $this->extremes($this->trierGeneral($places)),
            SystemeCroisement::Protege => $this->protege($this->trierTetes($places)),
            SystemeCroisement::TetesDeSerie => $this->tetesDeSerie($places),
            SystemeCroisement::Tirage => $this->tirage($places),
        };

        if ($graine !== null) {
            mt_srand();
        }

        return array_map(fn (array $duel): array => [$duel[0]['id'], $duel[1]['id']], $this->separerPoules($duels));
    }

    /**
     * Ordre des têtes de série dans un tableau de n places (1, n, n/2, n/2+1…) : 1 et 2 ne se croisent qu'en finale.
     *
     * @return list<int>
     */
    public static function ordreProtege(int $taille): array
    {
        $ordre = [1];

        while (count($ordre) < $taille) {
            $double = 2 * count($ordre);
            $suivant = [];

            foreach ($ordre as $position) {
                $suivant[] = $position;
                $suivant[] = $double + 1 - $position;
            }

            $ordre = $suivant;
        }

        return $ordre;
    }

    /**
     * Tous ensemble : points, différence, buts (moyennes), puis rang dans la poule.
     *
     * @param  list<array<string, mixed>>  $places
     * @return list<array<string, mixed>>
     */
    private function trierGeneral(array $places): array
    {
        usort($places, fn (array $a, array $b): int => [$b['cle'], $a['rang'], $a['ordrePoule']] <=> [$a['cle'], $b['rang'], $b['ordrePoule']]);

        return $places;
    }

    /**
     * Têtes de série : d'abord le rang dans la poule (les 1ers), puis les statistiques.
     *
     * @param  list<array<string, mixed>>  $places
     * @return list<array<string, mixed>>
     */
    private function trierTetes(array $places): array
    {
        usort($places, fn (array $a, array $b): int => [$a['rang'], $b['cle'], $a['ordrePoule']] <=> [$b['rang'], $a['cle'], $b['ordrePoule']]);

        return $places;
    }

    /**
     * Le meilleur contre le moins bon, le 2e contre l'avant-dernier…
     *
     * @param  list<array<string, mixed>>  $tries
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    private function extremes(array $tries): array
    {
        $nombre = count($tries);
        $duels = [];

        for ($i = 0; $i < intdiv($nombre, 2); $i++) {
            $duels[] = [$tries[$i], $tries[$nombre - 1 - $i]];
        }

        return $duels;
    }

    /**
     * @param  list<array<string, mixed>>  $tries
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    private function protege(array $tries): array
    {
        $nombre = count($tries);
        $taille = 1;

        while ($taille < $nombre) {
            $taille *= 2;
        }

        $positions = array_values(array_filter(self::ordreProtege($taille), fn (int $position): bool => $position <= $nombre));
        $duels = [];

        for ($i = 0; $i + 1 < count($positions); $i += 2) {
            $duels[] = [$tries[$positions[$i] - 1], $tries[$positions[$i + 1] - 1]];
        }

        return $duels;
    }

    /**
     * $regle(i, k) donne pour la poule i les couples [poule du 1er, poule du 2e].
     * $moities : les duels « retour » (1er B contre 2e A) vont dans l'autre moitié du tableau.
     * Les places non appariées (repêchés, poule sans partenaire…) sont ajoutées : les mieux classées contre les moins bien classées.
     *
     * @param  list<array<string, mixed>>  $places
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    private function parPoules(array $places, callable $regle, bool $moities): array
    {
        $poules = collect($places)->whereNotNull('poule')->sortBy('ordrePoule')->pluck('poule')->unique()->values()->all();
        $k = count($poules);
        $chercher = fn (mixed $poule, int $rang): ?array => collect($places)->first(fn (array $place): bool => $place['poule'] === $poule && $place['rang'] === $rang);

        $aller = $retour = [];
        $pris = [];

        if ($k >= 2) {
            for ($i = 0; $i < $k; $i++) {
                foreach ($regle($i, $k) as $n => [$pi, $pj]) {
                    $a = $chercher($poules[$pi], 1);
                    $b = $chercher($poules[$pj], 2);

                    if ($a === null || $b === null || isset($pris[(string) $a['id']]) || isset($pris[(string) $b['id']])) {
                        continue;
                    }

                    $pris[(string) $a['id']] = $pris[(string) $b['id']] = true;

                    if ($moities && $n === 1) {
                        $retour[] = [$a, $b];
                    } else {
                        $aller[] = [$a, $b];
                    }
                }
            }
        }

        $reste = array_values(array_filter($places, fn (array $place): bool => ! isset($pris[(string) $place['id']])));

        foreach ($this->extremes($this->trierTetes($reste)) as $duel) {
            if ($moities && count($retour) < count($aller)) {
                $retour[] = $duel;
            } else {
                $aller[] = $duel;
            }
        }

        return array_merge($aller, $retour);
    }

    /**
     * @param  list<array<string, mixed>>  $liste
     * @return list<array<string, mixed>>
     */
    private function melanger(array $liste): array
    {
        for ($i = count($liste) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$liste[$i], $liste[$j]] = [$liste[$j], $liste[$i]];
        }

        return $liste;
    }

    /**
     * @param  list<array<string, mixed>>  $places
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    private function tirage(array $places): array
    {
        $melangees = $this->melanger($places);
        $duels = [];

        for ($i = 0; $i + 1 < count($melangees); $i += 2) {
            $duels[] = [$melangees[$i], $melangees[$i + 1]];
        }

        return $duels;
    }

    /**
     * @param  list<array<string, mixed>>  $places
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    private function tetesDeSerie(array $places): array
    {
        $tries = $this->trierTetes($places);
        $moitie = intdiv(count($tries), 2);
        $tetes = array_slice($tries, 0, $moitie);
        $autres = $this->melanger(array_slice($tries, $moitie));
        $duels = [];

        foreach ($tetes as $tete) {
            $index = array_key_first(array_filter($autres, fn (array $autre): bool => $autre['poule'] === null || $autre['poule'] !== $tete['poule']))
                ?? array_key_first($autres);
            $duels[] = [$tete, $autres[$index]];
            unset($autres[$index]);
        }

        $positions = array_values(array_filter(self::ordreProtege(2 * count($duels)), fn (int $position): bool => $position <= count($duels)));

        return array_map(fn (int $position): array => $duels[$position - 1], $positions);
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function memePoule(array $a, array $b): bool
    {
        return $a['poule'] !== null && $a['poule'] === $b['poule'];
    }

    /**
     * Échange l'adversaire avec le duel le plus proche possible quand deux équipes de la même poule se retrouvent.
     *
     * @param  list<array{0: array<string, mixed>, 1: array<string, mixed>}>  $duels
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    private function separerPoules(array $duels): array
    {
        $nombre = count($duels);

        for ($i = 0; $i < $nombre; $i++) {
            if (! $this->memePoule($duels[$i][0], $duels[$i][1])) {
                continue;
            }

            $voisins = range(0, $nombre - 1);
            usort($voisins, fn (int $x, int $y): int => abs($x - $i) <=> abs($y - $i));

            foreach ($voisins as $k) {
                if ($k === $i) {
                    continue;
                }

                [$a, $b] = $duels[$i];
                [$c, $e] = $duels[$k];

                if (! $this->memePoule($a, $e) && ! $this->memePoule($c, $b)) {
                    [$duels[$i][1], $duels[$k][1]] = [$e, $b];

                    break;
                }
            }
        }

        return $duels;
    }
}
