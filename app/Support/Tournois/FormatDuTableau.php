<?php

namespace App\Support\Tournois;

use App\Enums\ChoixRepechage;
use App\Enums\FormatTournoi;

/**
 * Calcule la forme du tableau final d'un tournoi et vérifie qu'elle tient debout.
 *
 * Poules : les qualifiés directs vont dans un tableau de 2, 4, 8, 16 ou 32 places ; les places libres vont aux
 * « suivants » (rang N+1 de chaque poule, puis N+2… tant qu'il en faut), départagés selon le choix de repêchage.
 * Élimination classique : la plus petite puissance de 2 qui contient les équipes, de 2 à 64 équipes.
 */
final readonly class FormatDuTableau
{
    public const TAILLES_TABLEAU = [2, 4, 8, 16, 32];

    public const MAX_EQUIPES = 128;

    public const MAX_QUALIFIES_PAR_POULE = 4;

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
        ?ChoixRepechage $repechage = null,
    ): self {
        if ($maxEquipes === null || $maxEquipes < 2) {
            return new self(0, 0, null, 0, ['Le tournoi doit accueillir au moins 2 équipes.']);
        }

        if ($maxEquipes > $format->maxEquipes()) {
            $message = $format === FormatTournoi::EliminationDirecte
                ? 'En élimination directe classique, le tableau est limité à 64 équipes.'
                : 'Le tournoi ne peut pas dépasser '.$format->maxEquipes().' équipes.';

            return new self(0, 0, null, 0, [$message]);
        }

        if (! $format->aDesPoules()) {
            return new self(0, $maxEquipes, self::puissanceDeDeuxSuperieure($maxEquipes), 0, []);
        }

        if ($equipesParPoule === null || $equipesParPoule < 2) {
            return new self(0, 0, null, 0, ['Une poule doit compter au moins 2 équipes.']);
        }

        $maximumQualifies = min(self::MAX_QUALIFIES_PAR_POULE, $equipesParPoule - 1);

        if ($qualifiesParPoule === null || $qualifiesParPoule < 1 || $qualifiesParPoule > $maximumQualifies) {
            return new self(0, 0, null, 0, ['Le nombre de qualifiés par poule doit être compris entre 1 et '.$maximumQualifies.'.']);
        }

        $nombrePoules = (int) ceil($maxEquipes / $equipesParPoule);
        $taillesDesPoules = array_map(
            fn (int $i): int => min($equipesParPoule, $maxEquipes - $i * $equipesParPoule),
            range(0, $nombrePoules - 1),
        );
        $qualifiesDirects = array_sum(array_map(fn (int $taille): int => min($qualifiesParPoule, $taille), $taillesDesPoules));

        if ($qualifiesDirects > 32) {
            return new self($nombrePoules, $qualifiesDirects, null, 0, ["{$qualifiesDirects} qualifiés directs : le tableau final est limité à 32 équipes."]);
        }

        $tailleTableau = self::puissanceDeDeuxSuperieure($qualifiesDirects);
        $placesRepechage = $tailleTableau - $qualifiesDirects;
        $suivants = array_sum(array_map(fn (int $taille): int => max(0, $taille - $qualifiesParPoule), $taillesDesPoules));
        $candidatsNecessaires = $repechage === ChoixRepechage::Barrage ? 2 * $placesRepechage : $placesRepechage;
        $erreurs = [];

        if ($candidatsNecessaires > $suivants) {
            $erreurs[] = $repechage === ChoixRepechage::Barrage
                ? "Pas assez d’équipes classées pour organiser {$placesRepechage} barrage(s)."
                : "Pas assez d’équipes classées pour compléter le tableau ({$placesRepechage} place(s) libre(s)).";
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
     * Nom du premier tour éliminatoire pour un tableau de n places.
     */
    public static function premierTour(int $places): string
    {
        return match (true) {
            $places <= 2 => 'Finale',
            $places <= 4 => 'Demi-finales',
            $places <= 8 => 'Quarts de finale',
            $places <= 16 => 'Huitièmes de finale',
            $places <= 32 => 'Seizièmes de finale',
            default => 'Trente-deuxièmes de finale',
        };
    }

    /**
     * Phrase courte, pour l'organisateur et le public.
     */
    public function resume(): string
    {
        if ($this->tailleTableau === null) {
            return '';
        }

        if ($this->nombrePoules === 0) {
            return "Tableau de {$this->tailleTableau} places.";
        }

        $phrase = "{$this->nombrePoules} poule(s), {$this->qualifiesDirects} qualifié(s) direct(s), tableau de {$this->tailleTableau}, premier tour : "
            .self::premierTour($this->tailleTableau).'.';

        return $this->demandeUnRepechage()
            ? $phrase." {$this->placesRepechage} place(s) libre(s) à attribuer selon le système choisi."
            : $phrase;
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
