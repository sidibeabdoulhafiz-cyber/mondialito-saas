<?php

namespace App\Support;

use App\Models\Organisation;
use App\Models\Tournoi;
use Filament\Support\Colors\Color;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Charte graphique : celle du SaaS (config/marque.php), ou celle d'une organisation qui a mis son logo et sa couleur.
 */
final class Marque
{
    private const HEX = '/^#[0-9A-Fa-f]{6}$/';

    public static function nom(): string
    {
        return (string) config('marque.nom');
    }

    /**
     * Adresse du logo du SaaS, ou null tant que le fichier n'est pas déposé (le nom s'affiche alors).
     */
    public static function logo(bool $sombre = false): ?string
    {
        $chemin = (string) config($sombre ? 'marque.logo_sombre' : 'marque.logo');

        if ($chemin !== '' && is_file(public_path($chemin))) {
            return asset($chemin);
        }

        return $sombre ? self::logo() : null;
    }

    public static function favicon(): ?string
    {
        $chemin = (string) config('marque.favicon');

        return $chemin !== '' && is_file(public_path($chemin)) ? asset($chemin) : null;
    }

    /**
     * Couleur principale : celle de l'organisation si elle en a une, sinon celle du SaaS.
     */
    public static function couleur(?Organisation $organisation = null): string
    {
        $couleur = $organisation?->couleur;

        return is_string($couleur) && preg_match(self::HEX, $couleur) ? strtoupper($couleur) : self::couleurDuSaaS('principale');
    }

    /**
     * Couleur de l'espace équipe : celle de l'organisation si elle en a une, sinon celle du SaaS pour cet espace.
     */
    public static function couleurEquipe(?Organisation $organisation = null): string
    {
        return $organisation?->couleur && preg_match(self::HEX, $organisation->couleur)
            ? strtoupper($organisation->couleur)
            : self::couleurDuSaaS('equipe');
    }

    /**
     * Charte d'un tournoi : l'organisation avec le logo et la couleur de ce tournoi, s'il en a. Copie faite pour
     * l'affichage (pages, affiches, billets) : elle ne s'enregistre pas et ne change rien à l'organisation.
     */
    public static function pour(?Organisation $organisation, ?Tournoi $tournoi): ?Organisation
    {
        if (! $organisation || ! $tournoi || (blank($tournoi->logo) && blank($tournoi->couleur))) {
            return $organisation;
        }

        $charte = clone $organisation;

        return $charte->setRawAttributes(['logo' => $tournoi->logo ?: $organisation->logo, 'couleur' => $tournoi->couleur ?: $organisation->couleur] + $organisation->getAttributes(), true);
    }

    /**
     * Trois couleurs des pages publiques : « nuit » (fond foncé), « vif » (boutons et liens), « accent » (posé sur la nuit).
     * Pour une organisation qui a sa couleur, elles en sont tirées (l'accent : de la deuxième couleur du logo, comme sur les
     * affiches) et restent lisibles (contraste WCAG AA) quelle qu'elle soit.
     *
     * @return array{nuit: string, vif: string, accent: string}
     */
    public static function teintes(?Organisation $organisation = null): array
    {
        if (! is_string($organisation?->couleur) || ! preg_match(self::HEX, $organisation->couleur)) {
            return ['nuit' => self::couleurDuSaaS('nuit'), 'vif' => self::couleurDuSaaS('principale'), 'accent' => self::couleurDuSaaS('accent')];
        }

        $couleur = Gd::rgb($organisation->couleur);
        $nuit = self::jusquAuContraste($couleur, [0, 0, 0], [255, 255, 255], 11);

        return [
            'nuit' => self::hex($nuit),
            'vif' => self::hex(self::jusquAuContraste($couleur, [0, 0, 0], [255, 255, 255], 5)),
            'accent' => self::hex(self::jusquAuContraste(Gd::rgb(self::secondeCouleur($organisation) ?? $organisation->couleur), [255, 255, 255], $nuit, 7.5)),
        ];
    }

    /**
     * Feuille de style de la police, ou null si le fichier manque (la police du téléphone sert alors).
     */
    public static function police(): ?string
    {
        $chemin = (string) config('marque.police.css');

        return $chemin !== '' && is_file(public_path($chemin)) ? asset($chemin) : null;
    }

    /**
     * Rapport de contraste entre deux couleurs (WCAG) : de 1 à 21.
     *
     * @param  array{int, int, int}  $a
     * @param  array{int, int, int}  $b
     */
    public static function contraste(array $a, array $b): float
    {
        $clarte = fn (array $rgb): float => array_sum(array_map(function (int $valeur, float $poids): float {
            $part = $valeur / 255;

            return $poids * ($part <= 0.04045 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4);
        }, $rgb, [0.2126, 0.7152, 0.0722]));
        [$claire, $foncee] = [max($clarte($a), $clarte($b)), min($clarte($a), $clarte($b))];

        return ($claire + 0.05) / ($foncee + 0.05);
    }

    /**
     * Deuxième couleur du logo, gardée en cache : elle est relue à chaque page.
     */
    private static function secondeCouleur(Organisation $organisation): ?string
    {
        if (! $organisation->logo) {
            return null;
        }

        return Cache::remember('seconde-couleur:'.md5($organisation->logo.$organisation->couleur), now()->addDay(),
            fn (): string => (string) self::couleurSecondaire(Storage::disk('public')->path($organisation->logo), (string) $organisation->couleur)) ?: null;
    }

    /**
     * Rapproche une couleur du noir ou du blanc jusqu'à ce qu'elle se lise sur un fond.
     *
     * @param  array{int, int, int}  $couleur
     * @param  array{int, int, int}  $vers
     * @param  array{int, int, int}  $fond
     * @return array{int, int, int}
     */
    private static function jusquAuContraste(array $couleur, array $vers, array $fond, float $minimum): array
    {
        for ($part = 0.0; $part < 1; $part += 0.05) {
            $essai = array_map(fn (int $de, int $a): int => (int) round($de + ($a - $de) * $part), $couleur, $vers);

            if (self::contraste($essai, $fond) >= $minimum) {
                return $essai;
            }
        }

        return $vers;
    }

    /**
     * @param  array{int, int, int}  $rgb
     */
    private static function hex(array $rgb): string
    {
        return sprintf('#%02X%02X%02X', ...$rgb);
    }

    /**
     * Palette Filament (50 à 950) d'une couleur.
     *
     * @return array<int, string>
     */
    public static function palette(string $hex): array
    {
        return Color::hex($hex);
    }

    /**
     * Logo de l'organisation (disque public), ou null.
     */
    public static function logoDe(mixed $organisation): ?string
    {
        return $organisation instanceof Organisation && $organisation->logo ? Storage::disk('public')->url($organisation->logo) : null;
    }

    /**
     * Couleur dominante d'un logo : la teinte la plus présente parmi les pixels colorés (ni blancs, ni noirs,
     * ni gris, ni transparents). Null si le logo n'a pas de couleur franche.
     */
    public static function couleurDominante(string $fichier): ?string
    {
        return self::moyenne(collect(self::teintesDuLogo($fichier))->sortByDesc('n')->first());
    }

    /**
     * Deuxième couleur d'un logo : la plus présente après la principale, nettement différente d'elle. Null s'il n'en a qu'une.
     */
    public static function couleurSecondaire(string $fichier, string $principale): ?string
    {
        [$r, $g, $b] = Gd::rgb($principale);
        $repere = max($r, $g, $b) === min($r, $g, $b) ? null : self::teinte($r, $g, $b, max($r, $g, $b), min($r, $g, $b));
        $teintes = collect(self::teintesDuLogo($fichier));
        $total = $teintes->sum('n');

        return self::moyenne($teintes->filter(function (array $teinte, int $case) use ($repere, $total): bool {
            $ecart = $repere === null ? 180 : abs($case * 30 + 15 - $repere);

            return min($ecart, 360 - $ecart) >= 40 && $teinte['n'] >= max(8, $total * 0.06);
        })->sortByDesc('n')->first());
    }

    /**
     * @param  array{n: int, r: int, g: int, b: int}|null  $teinte
     */
    private static function moyenne(?array $teinte): ?string
    {
        return $teinte ? sprintf('#%02X%02X%02X', intdiv($teinte['r'], $teinte['n']), intdiv($teinte['g'], $teinte['n']), intdiv($teinte['b'], $teinte['n'])) : null;
    }

    /**
     * Pixels colorés d'un logo, rangés par teinte (12 cases de 30 degrés).
     *
     * @return array<int, array{n: int, r: int, g: int, b: int}>
     */
    private static function teintesDuLogo(string $fichier): array
    {
        if (! extension_loaded('gd') || ! is_file($fichier)) {
            return [];
        }

        $source = @imagecreatefromstring((string) file_get_contents($fichier));

        if (! $source) {
            return [];
        }

        $cote = 64;
        $image = imagecreatetruecolor($cote, $cote);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $cote, $cote, imagesx($source), imagesy($source));
        unset($source);

        /** @var array<int, array{n: int, r: int, g: int, b: int}> $teintes */
        $teintes = [];

        for ($y = 0; $y < $cote; $y++) {
            for ($x = 0; $x < $cote; $x++) {
                $pixel = imagecolorat($image, $x, $y);

                if ((($pixel >> 24) & 0x7F) > 64) {
                    continue;   // transparent
                }

                [$r, $g, $b] = [($pixel >> 16) & 0xFF, ($pixel >> 8) & 0xFF, $pixel & 0xFF];
                $max = max($r, $g, $b);
                $min = min($r, $g, $b);

                if ($max < 40 || $min > 225 || ($max - $min) < 40) {
                    continue;   // noir, blanc ou gris
                }

                $teinte = self::teinte($r, $g, $b, $max, $min);
                $case = intdiv($teinte, 30);
                $teintes[$case] ??= ['n' => 0, 'r' => 0, 'g' => 0, 'b' => 0];
                $teintes[$case]['n']++;
                $teintes[$case]['r'] += $r;
                $teintes[$case]['g'] += $g;
                $teintes[$case]['b'] += $b;
            }
        }

        return $teintes;
    }

    private static function couleurDuSaaS(string $cle): string
    {
        $couleur = (string) config('marque.couleurs.'.$cle);

        return preg_match(self::HEX, $couleur) ? strtoupper($couleur) : '#0C00FF';
    }

    /**
     * Teinte en degrés (0 à 359).
     */
    private static function teinte(int $r, int $g, int $b, int $max, int $min): int
    {
        $ecart = $max - $min;
        $h = match ($max) {
            $r => fmod(($g - $b) / $ecart, 6),
            $g => ($b - $r) / $ecart + 2,
            default => ($r - $g) / $ecart + 4,
        };

        return ((int) round($h * 60) + 360) % 360;
    }
}
