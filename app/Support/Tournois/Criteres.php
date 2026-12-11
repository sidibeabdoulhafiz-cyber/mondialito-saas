<?php

namespace App\Support\Tournois;

/**
 * Catalogue des critères de classement et de départage, calculés uniquement à partir des données réelles
 * (scores validés, cartons enregistrés). Repris de Mondialito Sports (App\Services\Competition\Criteres).
 */
final class Criteres
{
    /**
     * clé => [libellé, explication courte, sens : « haut » (plus = mieux) ou « bas » (moins = mieux)]
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const LISTE = [
        'difference_buts' => ['Différence de buts', 'Buts marqués moins buts encaissés.', 'haut'],
        'buts_marques' => ['Meilleure attaque', 'Le plus de buts marqués.', 'haut'],
        'buts_encaisses' => ['Meilleure défense', 'Le moins de buts encaissés.', 'bas'],
        'fair_play' => ['Fair-play', 'Le moins de points de pénalité selon le barème des cartons.', 'bas'],
        'cartons_jaunes' => ['Moins de cartons jaunes', 'Le moins de cartons jaunes.', 'bas'],
        'victoires' => ['Plus de victoires', 'Le plus de matchs gagnés.', 'haut'],
        'confrontation_directe' => ['Confrontation directe', 'Les résultats des matchs entre les équipes à égalité.', 'haut'],
        'tirage_au_sort' => ['Tirage au sort', 'Ordre tiré au sort par le serveur, une seule fois, et conservé.', 'haut'],
    ];

    /**
     * Règle générale par défaut.
     *
     * @var list<string>
     */
    public const DEFAUT = ['difference_buts', 'buts_marques', 'cartons_jaunes'];

    /**
     * Barème du fair-play par défaut (points de pénalité), modifiable par tournoi.
     *
     * @var array{jaune: int, jaune_rouge: int, rouge: int}
     */
    public const BAREME_DEFAUT = ['jaune' => 1, 'jaune_rouge' => 3, 'rouge' => 3];

    public static function libelle(string $cle): string
    {
        return self::LISTE[$cle][0] ?? $cle;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_map(fn (array $critere): string => $critere[0], self::LISTE);
    }

    /**
     * Garde les critères connus, sans doublon, dans l'ordre donné.
     *
     * @param  array<mixed>  $criteres
     * @return list<string>
     */
    public static function nettoyer(array $criteres): array
    {
        return array_values(array_unique(array_filter(
            $criteres,
            fn (mixed $critere): bool => is_string($critere) && isset(self::LISTE[$critere]),
        )));
    }
}
