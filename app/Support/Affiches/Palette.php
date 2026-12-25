<?php

namespace App\Support\Affiches;

use App\Models\Organisation;
use App\Support\Gd;
use App\Support\Marque;
use Illuminate\Support\Facades\Storage;

/**
 * Couleurs d'une affiche : celles du logo de l'organisateur. La principale fait le fond, la seconde du logo (ou une
 * teinte claire de la première) fait les titres et les repères ; le contraste avec le texte est toujours gardé.
 */
final readonly class Palette
{
    /**
     * @param  array{0: int, 1: int, 2: int}  $fond
     * @param  array{0: int, 1: int, 2: int}  $sombre
     * @param  array{0: int, 1: int, 2: int}  $accent
     * @param  array{0: int, 1: int, 2: int}  $encre
     * @param  array{0: int, 1: int, 2: int}  $barre
     * @param  array{0: int, 1: int, 2: int}  $encreBarre
     * @param  array{0: int, 1: int, 2: int}  $motif
     */
    private function __construct(public array $fond, public array $sombre, public array $accent, public array $encre, public array $barre, public array $encreBarre, public array $motif) {}

    public static function de(Organisation $organisation, bool $claire = false): self
    {
        $principale = $fonce = Gd::rgb(Marque::couleur($organisation));
        $seconde = $organisation->logo ? Marque::couleurSecondaire(Storage::disk('public')->path($organisation->logo), Marque::couleur($organisation)) : null;

        while (self::clarte($fonce) > 85) {
            $fonce = Gd::melange($fonce, [0, 0, 0], 0.1);
        }

        $sombre = Gd::melange($fonce, [4, 6, 14], 0.6);

        if ($claire) {
            return new self([250, 250, 252], $sombre, $fonce, $sombre, $fonce, Gd::BLANC, Gd::melange($principale, Gd::BLANC, 0.2));
        }

        $accent = $seconde ? Gd::rgb($seconde) : self::vive($principale);

        while (self::clarte($accent) - self::clarte($fonce) < 95) {
            $accent = Gd::melange($accent, Gd::BLANC, 0.12);
        }

        return new self($fonce, $sombre, $accent, Gd::BLANC, [248, 249, 252], $sombre, Gd::melange($fonce, Gd::BLANC, 0.35));
    }

    /**
     * Logo d'une seule couleur : la même teinte, en clair et vif.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     * @return array{0: int, 1: int, 2: int}
     */
    private static function vive(array $rgb): array
    {
        $max = max(1, ...$rgb);

        return Gd::melange(array_map(fn (int $valeur): int => intdiv($valeur * 255, $max), $rgb), Gd::BLANC, 0.35);
    }

    /**
     * Texte lisible sur cette couleur.
     *
     * @param  array{0: int, 1: int, 2: int}  $couleur
     * @return array{0: int, 1: int, 2: int}
     */
    public function sur(array $couleur): array
    {
        return self::clarte($couleur) > 140 ? $this->sombre : Gd::BLANC;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private static function clarte(array $rgb): float
    {
        return 0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2];
    }
}
