<?php

namespace App\Support\Tournois;

use App\Enums\FormatTournoi;

/**
 * Calcule la forme du tableau final d'un tournoi et vérifie qu'elle tient debout.
 *
 * Règles (cahier des charges) : le tableau final compte 2, 4, 8, 16 ou 32 places ;
 * en format poules, les places laissées libres par les qualifiés directs sont prises
 * par repêchage, au plus une équipe par poule (celle classée juste après la ligne).
 */
final readonly class FormatDuTableau
{
    public const TAILLES_TABLEAU = [2, 4, 8, 16, 32];

    public const MAX_EQUIPES = 128;

    /**
     * @param  list<string>  $erreurs
     */
    private function __construct(
        public int $nombrePoules,
        public int $qualifiesDirects,
        public ?int $tailleTableau,
        public int $placesRepechage,
        public array $erreurs,
    ) {}

    public static function calculer(
        FormatTournoi $format,
        ?int $maxEquipes,
        ?int $equipesParPoule = null,
        ?int $qualifiesParPoule = null,
    ): self {
        $erreurs = [];

        if ($maxEquipes === null || $maxEquipes < 2) {
            return new self(0, 0, null, 0, ['Le tournoi doit accueillir au moins 2 équipes.']);
        }

        if ($maxEquipes > self::MAX_EQUIPES) {
            return new self(0, 0, null, 0, ['Le tournoi ne peut pas dépasser '.self::MAX_EQUIPES.' équipes.']);
        }

        if (! $format->aDesPoules()) {
            if ($format === FormatTournoi::EliminationDirecte && $maxEquipes > 32) {
                $erreurs[] = 'En élimination directe, le tableau est limité à 32 équipes.';
            }

            return new self(0, $maxEquipes, self::puissanceDeDeuxSuperieure($maxEquipes), 0, $erreurs);
        }

        if ($equipesParPoule === null || $equipesParPoule < 3) {
            return new self(0, 0, null, 0, ['Une poule doit compter au moins 3 équipes.']);
        }

        if ($qualifiesParPoule === null || $qualifiesParPoule < 1 || $qualifiesParPoule >= $equipesParPoule) {
            return new self(0, 0, null, 0, ['Le nombre de qualifiés par poule doit être compris entre 1 et '.($equipesParPoule - 1).'.']);
        }

        $nombrePoules = (int) ceil($maxEquipes / $equipesParPoule);

        if ($nombrePoules < 2) {
            return new self($nombrePoules, 0, null, 0, ['Il faut au moins 2 poules : augmentez le nombre d\'équipes ou réduisez la taille des poules.']);
        }

        $qualifiesDirects = $nombrePoules * $qualifiesParPoule;

        if ($qualifiesDirects > 32) {
            return new self($nombrePoules, $qualifiesDirects, null, 0, ["{$qualifiesDirects} qualifiés directs : le tableau final est limité à 32 équipes."]);
        }

        $tailleTableau = self::puissanceDeDeuxSuperieure($qualifiesDirects);
        $placesRepechage = $tailleTableau - $qualifiesDirects;

        if ($placesRepechage > $nombrePoules) {
            $erreurs[] = "Il manque {$placesRepechage} équipes pour compléter un tableau de {$tailleTableau}, mais le repêchage ne prend qu'une équipe par poule ({$nombrePoules} poules). Changez le nombre de qualifiés par poule.";
        }

        return new self($nombrePoules, $qualifiesDirects, $tailleTableau, $placesRepechage, $erreurs);
    }

    public function estValide(): bool
    {
        return $this->erreurs === [];
    }

    public function demandeUnRepechage(): bool
    {
        return $this->placesRepechage > 0;
    }

    /**
     * Phrase courte, pour l'organisateur.
     */
    public function resume(): string
    {
        if ($this->tailleTableau === null) {
            return '';
        }

        if ($this->nombrePoules === 0) {
            return "Tableau de {$this->tailleTableau} places.";
        }

        $phrase = "{$this->nombrePoules} poules, {$this->qualifiesDirects} qualifiés directs, tableau final de {$this->tailleTableau}";

        return $this->demandeUnRepechage()
            ? $phrase.", dont {$this->placesRepechage} place(s) par repêchage."
            : $phrase.'.';
    }

    private static function puissanceDeDeuxSuperieure(int $nombre): int
    {
        $taille = 2;

        while ($taille < $nombre) {
            $taille *= 2;
        }

        return $taille;
    }
}
