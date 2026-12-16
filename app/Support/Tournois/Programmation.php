<?php

namespace App\Support\Tournois;

use App\Enums\StatutRencontre;
use App\Exceptions\RegleTournoiEnfreinte;
use App\Models\Rencontre;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Programmation en masse (reprise de Mondialito Sports : ProgrammationService) : les matchs reçoivent une date et
 * une heure, du premier au dernier jour donnés, seulement les jours de match cochés, aux heures indiquées, sur un
 * ou plusieurs terrains. Les matchs gardent leur ordre (journées de poule) ; une équipe ne joue jamais deux matchs à
 * la même heure et, si demandé, jamais deux fois le même jour.
 */
final class Programmation
{
    /**
     * @param  Collection<int, Rencontre>  $rencontres
     * @param  list<int>  $jours  jours de la semaine (1 = lundi … 7 = dimanche)
     * @param  list<string>  $heures  « 15:00 », « 17h30 »…
     * @param  list<string>  $terrains
     * @return array{programmes: int, restants: int}
     *
     * @throws RegleTournoiEnfreinte
     */
    public static function programmer(Collection $rencontres, mixed $du, mixed $au, array $jours, array $heures, array $terrains = [], bool $unMatchParJour = true): array
    {
        $creneaux = self::creneaux($du, $au, $jours, self::heures($heures), self::terrains($terrains));

        $aPlacer = $rencontres
            ->filter(fn (Rencontre $rencontre): bool => in_array($rencontre->statut, [StatutRencontre::Planifie, StatutRencontre::Reporte], true) && ! $rencontre->forfait)
            ->sortBy('id')
            ->values();

        $pris = [];
        $equipesALHeure = [];
        $equipesDuJour = [];
        $programmes = 0;

        DB::transaction(function () use ($aPlacer, $creneaux, $unMatchParJour, &$pris, &$equipesALHeure, &$equipesDuJour, &$programmes): void {
            foreach ($aPlacer as $rencontre) {
                $equipes = [(int) $rencontre->equipe_domicile_id, (int) $rencontre->equipe_exterieur_id];

                foreach ($creneaux as $i => [$moment, $terrain]) {
                    $heure = $moment->format('Y-m-d H:i');
                    $jour = $moment->toDateString();

                    $occupee = fn (int $equipe): bool => isset($equipesALHeure[$heure][$equipe]) || ($unMatchParJour && isset($equipesDuJour[$jour][$equipe]));

                    if (isset($pris[$i]) || $occupee($equipes[0]) || $occupee($equipes[1])) {
                        continue;
                    }

                    Resultats::programmer($rencontre, $moment, $terrain ?? $rencontre->terrain);

                    $pris[$i] = true;
                    foreach ($equipes as $equipe) {
                        $equipesALHeure[$heure][$equipe] = true;
                        $equipesDuJour[$jour][$equipe] = true;
                    }
                    $programmes++;

                    continue 2;
                }
            }
        });

        return ['programmes' => $programmes, 'restants' => $aPlacer->count() - $programmes];
    }

    /**
     * Créneaux dans l'ordre : chaque jour de match, chaque heure, chaque terrain.
     *
     * @param  list<int>  $jours
     * @param  list<string>  $heures
     * @param  list<?string>  $terrains
     * @return list<array{0: Carbon, 1: ?string}>
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function creneaux(mixed $du, mixed $au, array $jours, array $heures, array $terrains): array
    {
        $jours = array_values(array_intersect(array_map('intval', $jours), range(1, 7)));

        if ($jours === []) {
            throw new RegleTournoiEnfreinte('Cochez au moins un jour de match.');
        }

        if (blank($du) || blank($au)) {
            throw new RegleTournoiEnfreinte('Indiquez le premier et le dernier jour.');
        }

        $debut = Carbon::parse($du)->startOfDay();
        $fin = Carbon::parse($au)->endOfDay();

        if ($fin->lt($debut)) {
            throw new RegleTournoiEnfreinte('Le dernier jour doit venir après le premier.');
        }

        if ($debut->diffInDays($fin) > 366) {
            throw new RegleTournoiEnfreinte('La période ne peut pas dépasser un an.');
        }

        $creneaux = [];
        for ($jour = $debut->copy(); $jour->lte($fin); $jour->addDay()) {
            if (! in_array($jour->isoWeekday(), $jours, true)) {
                continue;
            }

            foreach ($heures as $heure) {
                [$h, $m] = array_map('intval', explode(':', $heure));

                foreach ($terrains as $terrain) {
                    $creneaux[] = [$jour->copy()->setTime($h, $m), $terrain];
                }
            }
        }

        return $creneaux;
    }

    /**
     * @param  list<string>  $heures
     * @return list<string>
     *
     * @throws RegleTournoiEnfreinte
     */
    private static function heures(array $heures): array
    {
        $propres = collect($heures)
            ->map(fn (mixed $heure): string => str_replace(['h', 'H'], ':', trim((string) $heure)))
            ->map(fn (string $heure): string => preg_match('/^(\d{1,2}):?$/', $heure, $m) ? $m[1].':00' : $heure)
            ->filter(fn (string $heure): bool => (bool) preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $heure))
            ->map(fn (string $heure): string => str_pad($heure, 5, '0', STR_PAD_LEFT))
            ->unique()->sort()->values()->all();

        if ($propres === []) {
            throw new RegleTournoiEnfreinte('Indiquez au moins une heure de match (par exemple 15:00).');
        }

        return $propres;
    }

    /**
     * @param  list<string>  $terrains
     * @return list<?string>
     */
    private static function terrains(array $terrains): array
    {
        $propres = collect($terrains)->map(fn (mixed $terrain): string => mb_substr(trim((string) $terrain), 0, 120))->filter()->unique()->values()->all();

        return $propres === [] ? [null] : $propres;
    }
}
