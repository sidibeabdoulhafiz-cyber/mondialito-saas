<?php

namespace App\Support\Tournois;

use App\Enums\FormatTournoi;
use App\Enums\SystemeCroisement;
use App\Models\Tournoi;

/**
 * Modèles de tournois prêts (cahier des charges) : un format complet et cohérent, que l'organisateur peut encore
 * modifier tant que les inscriptions ne sont pas ouvertes.
 */
final class ModelesTournoi
{
    /** @var array<string, array{libelle: string, aide: string, format: array<string, mixed>}> */
    private const MODELES = [
        'quartier' => ['libelle' => 'Tournoi de quartier · 8 équipes', 'aide' => '2 poules de 4, puis demi-finales et finale.',
            'format' => ['format' => FormatTournoi::PoulesEtPhaseFinale, 'max_equipes' => 8, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2, 'systeme_croisement' => SystemeCroisement::Rotation]],
        'classique' => ['libelle' => 'Mondialito classique · 16 équipes', 'aide' => '4 poules de 4, puis quarts, demi-finales et finale.',
            'format' => ['format' => FormatTournoi::PoulesEtPhaseFinale, 'max_equipes' => 16, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2, 'systeme_croisement' => SystemeCroisement::Rotation]],
        'grand' => ['libelle' => 'Grand tournoi · 32 équipes', 'aide' => '8 poules de 4, puis huitièmes jusqu’à la finale.',
            'format' => ['format' => FormatTournoi::PoulesEtPhaseFinale, 'max_equipes' => 32, 'equipes_par_poule' => 4, 'qualifies_par_poule' => 2, 'systeme_croisement' => SystemeCroisement::Rotation]],
        'coupe' => ['libelle' => 'Coupe d’un week-end · 8 équipes', 'aide' => 'Élimination directe : une défaite et c’est fini.',
            'format' => ['format' => FormatTournoi::EliminationDirecte, 'max_equipes' => 8]],
        'grande_coupe' => ['libelle' => 'Grande coupe · 16 équipes', 'aide' => 'Élimination directe, des huitièmes à la finale.',
            'format' => ['format' => FormatTournoi::EliminationDirecte, 'max_equipes' => 16]],
    ];

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_map(fn (array $modele): string => $modele['libelle'], self::MODELES);
    }

    /**
     * @return array<string, string>
     */
    public static function aides(): array
    {
        return array_map(fn (array $modele): string => $modele['aide'], self::MODELES);
    }

    /**
     * Brouillon tiré d'un modèle.
     *
     * @param  array<string, mixed>  $donnees  nom, lieu, dates, inscriptions
     */
    public static function creer(string $modele, array $donnees): Tournoi
    {
        abort_unless(array_key_exists($modele, self::MODELES), 422);

        return Tournoi::query()->create([
            ...collect($donnees)->only(['nom', 'lieu', 'description', 'date_debut', 'date_fin', 'montant_inscription', 'max_joueurs_equipe', 'petite_finale'])
                ->reject(fn (mixed $valeur): bool => $valeur === null)->all(),
            ...self::MODELES[$modele]['format'],
        ]);
    }
}
