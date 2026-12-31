<?php

namespace App\Support\Affiches;

use App\Enums\TypeAffiche;
use App\Models\Affiche;
use App\Models\Equipe;
use App\Models\ModeleAffiche;
use App\Models\Organisation;
use App\Models\Partenaire;
use App\Support\Filigrane;
use App\Support\Gd;
use GdImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Base commune des affiches : fond aux couleurs du logo, marges, en-tête, partenaires, pied et grain. Toutes les mesures
 * sont données pour une affiche large de 1080 ; aucun texte ni logo ne sort des marges.
 */
abstract class Dessin
{
    public const VERSION = 2;

    public const L = 1080;

    public const MARGE = 90;

    protected GdImage $im;

    protected Palette $palette;

    protected ModeleAffiche $modele;

    protected float $h;

    /** Première et dernière lignes utilisables. */
    protected float $haut;

    protected float $bas;

    /** Bords gauche et droit des lignes. */
    protected float $g = self::MARGE;

    protected float $d = self::L - self::MARGE;

    /**
     * @param  Collection<int, Partenaire>  $partenaires
     * @param  array{0: int, 1: int}  $format
     */
    final public function __construct(protected readonly Affiche $affiche, protected readonly Collection $partenaires, private readonly array $format)
    {
        // Dessinée deux fois plus grande à l'écran, puis réduite : les bords sont lisses.
        $loupe = $format[0] < 2000 ? 2 : 1;
        $this->im = Gd::toile($format[0] * $loupe, $format[1] * $loupe);
        $this->h = $format[1] * self::L / $format[0];
        $this->modele = $affiche->modele ?? new ModeleAffiche;
        $this->palette = Palette::de($affiche->organisation, $this->estClaire());
        // Une story garde le haut et le bas libres : le téléphone y pose ses boutons.
        $story = $this->h > 1700;
        $this->haut = $story ? 200 : 84;
        $this->bas = $this->h - ($story ? 210 : 74);
    }

    /**
     * @param  Collection<int, Partenaire>  $partenaires
     * @param  array{0: int, 1: int}  $format
     */
    public static function pour(Affiche $affiche, Collection $partenaires, array $format): GdImage
    {
        $liste = $affiche->type->estUneListe();
        $classe = match ($affiche->modele?->composition) {
            'grand-titre' => GrandTitre::class,
            'diagonale' => Diagonale::class,
            'billet' => Billet::class,
            'stade' => Stade::class,
            default => $liste ? DessinDeListe::class : DessinDeMatch::class,
        };

        return (new $classe($affiche, $partenaires, $format))->image();
    }

    /**
     * Modèle montré avec des équipes d'exemple, aux couleurs de l'organisation, en JPEG. Null sans GD.
     *
     * @param  array{0: int, 1: int}  $format
     */
    public static function exemple(ModeleAffiche $modele, TypeAffiche $type, ?Organisation $organisation = null, array $format = [540, 675]): ?string
    {
        if (! Gd::disponible()) {
            return null;
        }

        $organisation ??= new Organisation(['nom' => 'Votre tournoi', 'slug' => 'votre-tournoi']);
        $cle = 'exemple-affiche:'.md5((string) json_encode([self::VERSION, $modele->id, $modele->updated_at, $type, $format, $organisation->only(['logo', 'couleur', 'slug', 'nom']), Filigrane::pour($organisation), now()->toDateString()]));

        // En base64 : le cache de la base de données ne garde que du texte.
        return base64_decode(Cache::remember($cle, now()->addDay(), function () use ($modele, $type, $organisation, $format): string {
            $exemple = new Exemple($type, $organisation, $modele);

            return base64_encode(Gd::jpeg(self::pour($exemple->affiche, $exemple->partenaires(), $format), 84));
        }));
    }

    /**
     * Vignette d'un modèle pour la console, en adresse « data: ».
     */
    public static function apercu(ModeleAffiche $modele): ?string
    {
        $image = self::exemple($modele, TypeAffiche::tryFrom((string) ($modele->types[0] ?? '')) ?? TypeAffiche::Match, null, [240, 300]);

        return $image ? 'data:image/jpeg;base64,'.base64_encode($image) : null;
    }

    abstract protected function corps(): void;

    /**
     * Fond clair, textes foncés.
     */
    protected function estClaire(): bool
    {
        return $this->modele->est_clair;
    }

    /**
     * Fond de la mise en page, quand le modèle n'en impose pas un autre.
     */
    protected function fondPropre(): void
    {
        $this->geometrie();
    }

    private function image(): GdImage
    {
        $this->fond();
        $this->corps();
        $this->grain();

        if (imagesx($this->im) === $this->format[0]) {
            return $this->im;
        }

        $finale = Gd::toile(...$this->format);
        imagecopyresampled($finale, $this->im, 0, 0, 0, 0, $this->format[0], $this->format[1], imagesx($this->im), imagesy($this->im));

        return $finale;
    }

    // ── Mesures et tracés ──────────────────────────────────────────────────────────────────────────

    protected function u(float $valeur): int
    {
        return (int) round($valeur * imagesx($this->im) / self::L);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    protected function texte(string $texte, float $taille, int $graisse, array $rgb, float $x, float $y, string $ancre = 'g', float $opacite = 1.0): void
    {
        Gd::texte($this->im, $texte, $this->u($taille), $graisse, $rgb, $this->u($x), $this->u($y), $ancre, $opacite);
    }

    /**
     * Texte sur une ligne, réduit puis coupé s'il le faut pour tenir dans la largeur.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    protected function ligne(string $texte, float $max, float $min, int $graisse, array $rgb, float $x, float $y, float $largeur, string $ancre = 'g', float $opacite = 1.0): void
    {
        $taille = Gd::ajuster($texte, $this->u($largeur), $this->u($max), $this->u($min), $graisse);
        Gd::texte($this->im, Gd::lignes($texte, $taille, $graisse, $this->u($largeur), 1)[0] ?? '', $taille, $graisse, $rgb, $this->u($x), $this->u($y), $ancre, $opacite);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    protected function rect(float $x, float $y, float $l, float $h, array $rgb, float $rayon = 0, float $opacite = 1.0): void
    {
        if ($rayon > 0 && $opacite < 1) {
            Gd::carteTranslucide($this->im, $this->u($x), $this->u($y), $this->u($l), $this->u($h), $this->u($rayon), $rgb, (int) ($opacite * 100));
        } elseif ($rayon > 0) {
            Gd::rectArrondi($this->im, $this->u($x), $this->u($y), $this->u($l), $this->u($h), $this->u($rayon), Gd::c($this->im, $rgb));
        } else {
            imagefilledrectangle($this->im, $this->u($x), $this->u($y), $this->u($x + $l), $this->u($y + $h), Gd::c($this->im, $rgb, $opacite));
        }
    }

    /**
     * @param  list<array{0: float|int, 1: float|int}>  $points
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    protected function forme(array $points, array $rgb, float $opacite = 1.0): void
    {
        imagefilledpolygon($this->im, array_merge(...array_map(fn (array $point): array => [$this->u($point[0]), $this->u($point[1])], $points)), Gd::c($this->im, $rgb, $opacite));
    }

    /**
     * Image entière, centrée dans son cadre, jamais déformée.
     */
    protected function centrer(GdImage $source, float $x, float $y, float $l, float $h): void
    {
        $ratio = min($this->u($l) / imagesx($source), $this->u($h) / imagesy($source));
        $nl = max(1, (int) (imagesx($source) * $ratio));
        $nh = max(1, (int) (imagesy($source) * $ratio));
        imagecopyresampled($this->im, $source, $this->u($x) + intdiv($this->u($l) - $nl, 2), $this->u($y) + intdiv($this->u($h) - $nh, 2), 0, 0, $nl, $nh, imagesx($source), imagesy($source));
    }

    protected function logoEquipe(?Equipe $equipe, float $cx, float $cy, float $diametre): void
    {
        Gd::rond($this->im, $equipe?->logo, $equipe?->nom ?? '?', $this->u($cx), $this->u($cy), $this->u($diametre), null);
    }

    // ── Parties communes ───────────────────────────────────────────────────────────────────────────

    /**
     * Fond plein et motif ton sur ton ; l'accent ne touche que les coins.
     */
    protected function fond(): void
    {
        $p = $this->palette;

        for ($y = 0; $y < $this->h; $y += 2) {
            $this->rect(0, $y, self::L, 2, Gd::melange($p->fond, $this->estClaire() ? [232, 234, 240] : $p->sombre, 0.55 * $y / $this->h));
        }

        match ($this->modele->decor) {
            'rayures' => $this->rayures(),
            'arcs' => $this->arcs(),
            'vagues' => $this->vagues(),
            'image' => $this->imageDuGraphiste(),
            'geometrie' => $this->geometrie(),
            default => $this->fondPropre(),
        };
    }

    private function geometrie(): void
    {
        $motif = $this->palette->motif;
        $h = $this->h;
        $this->forme([[560, 0], [760, 0], [380, $h * 0.42], [180, $h * 0.42]], $motif, 0.12);
        $this->forme([[-40, $h * 0.62], [330, $h * 0.5], [520, $h * 0.78], [60, $h * 0.93]], $motif, 0.1);
        $this->forme([[700, $h], [900, $h * 0.72], [1080, $h * 0.72], [1080, $h]], $motif, 0.1);

        foreach ([[960, $h * 0.2, 130], [150, $h * 0.33, 80], [905, $h * 0.6, 95]] as [$x, $y, $r]) {
            $this->forme(array_map(fn (int $i): array => [$x + $r * cos(deg2rad(60 * $i + 30)), $y + $r * sin(deg2rad(60 * $i + 30))], range(0, 5)), $motif, 0.13);
        }

        for ($i = 0; $i < 5; $i++) {
            $x = 790 + $i * 56;
            $this->forme([[$x, $h], [$x + 26, $h], [$x + 146, $h - 200], [$x + 120, $h - 200]], $motif, 0.16);
        }

        // Rubans des coins, à la couleur d'accent.
        $this->courbe(0, 0, 330, 74, $this->palette->accent);
        $this->courbe(0, 0, 250, 40, Gd::BLANC);
        $this->courbe(self::L, $h, -330, -74, $this->palette->accent);
        $this->courbe(self::L, $h, -250, -40, Gd::BLANC);
    }

    /**
     * Aile courbe partant d'un coin.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private function courbe(float $x, float $y, float $l, float $h, array $rgb): void
    {
        $points = [[$x, $y]];

        for ($i = 0; $i <= 24; $i++) {
            $t = $i / 24;
            $points[] = [$x + $l * (1 - $t), $y + $h * $t ** 1.8];
        }

        $this->forme($points, $rgb);
    }

    /**
     * Fond envoyé par le graphiste de la plateforme, teinté à la couleur de l'organisateur.
     */
    private function imageDuGraphiste(): void
    {
        $image = Gd::charger($this->modele->image);

        if (! $image) {
            $this->geometrie();

            return;
        }

        Gd::couvrir($this->im, $image, 0, 0, imagesx($this->im), imagesy($this->im));
        $this->rect(0, 0, self::L, $this->h, $this->palette->fond, 0, $this->modele->teinte / 100);
    }

    private function rayures(): void
    {
        $h = $this->h;

        foreach ([[-260, 90, 0.14], [-60, 150, 0.1], [240, 90, 0.14], [470, 170, 0.09], [790, 90, 0.14], [1010, 150, 0.1], [1330, 90, 0.14]] as [$x, $l, $opacite]) {
            $this->forme([[$x + 420, 0], [$x + 420 + $l, 0], [$x + $l - 420, $h], [$x - 420, $h]], $this->palette->motif, $opacite);
        }

        $this->rect(0, $h - 14, self::L, 14, $this->palette->accent);
    }

    private function arcs(): void
    {
        foreach ([[-0.12, 1.02], [1.12, 1.02]] as [$x, $diametre]) {
            imagefilledellipse($this->im, $this->u(self::L * $x), $this->u($this->h / 2), $this->u(self::L * $diametre), $this->u($this->h * 1.16), Gd::c($this->im, $this->palette->sombre, 0.42));
        }

        imagesetthickness($this->im, $this->u(8));

        foreach ([0, 1, 2] as $i) {
            imagearc($this->im, $this->u(self::L), 0, $this->u(150 - $i * 40), $this->u(150 - $i * 40), 90, 180, Gd::c($this->im, $this->palette->accent, 0.9 - $i * 0.25));
        }

        imagesetthickness($this->im, 1);
    }

    private function vagues(): void
    {
        $h = $this->h;
        $this->forme([[self::L, 0], [self::L, $h * 0.32], [620, 0]], $this->palette->motif, 0.06);
        $this->forme([[0, $h * 0.3], [430, $h * 0.62], [0, $h * 0.85]], $this->palette->motif, 0.06);

        foreach ([[46, 26, 0.0, $this->palette->motif], [28, 22, 1.4, $this->palette->accent]] as [$hauteur, $creux, $phase, $rgb]) {
            $points = [[0, $h], [0, $h]];

            for ($x = 0; $x <= self::L; $x += 20) {
                $points[] = [$x, $h - $hauteur + $creux * sin($phase + $x / 210)];
            }

            $this->forme([...$points, [self::L, $h]], $rgb);
        }
    }

    /**
     * Logo de l'organisateur sur une carte blanche : il garde ses couleurs sur tous les fonds. Renvoie sa largeur.
     */
    protected function logo(float $x, float $y, float $hauteur, string $ancre = 'g'): float
    {
        $logo = Gd::charger($this->affiche->organisation->logo);

        if (! $logo) {
            return 0;
        }

        $largeur = max($hauteur, min($hauteur * 2.4, ($hauteur - 24) * imagesx($logo) / imagesy($logo) + 24));
        $x -= $ancre === 'c' ? $largeur / 2 : 0;
        $this->rect($x, $y, $largeur, $hauteur, Gd::BLANC, 20);
        $this->centrer($logo, $x + 12, $y + 12, $largeur - 24, $hauteur - 24);

        return $largeur;
    }

    /**
     * Pied et partenaires, dans les marges. Renvoie la ligne au-dessus de laquelle le contenu doit rester.
     */
    protected function pied(): float
    {
        $organisation = $this->affiche->organisation;
        $mention = Filigrane::pour($organisation);
        $site = $organisation->slug.'.'.config('app.domaine');
        $largeur = self::L - 2 * self::MARGE;
        $this->ligne($site, 19, 13, 700, $this->palette->encre, $mention ? self::MARGE : self::L / 2, $this->bas, $mention ? $largeur * 0.52 : $largeur, $mention ? 'g' : 'c', 0.9);

        if ($mention) {
            $this->ligne($mention, 19, 13, 700, $this->palette->encre, self::L - self::MARGE, $this->bas, $largeur * 0.44, 'd', 0.9);
        }

        $nombre = $this->partenaires->count();

        if ($nombre === 0 || $this->affiche->type->montreLesPartenaires()) {
            return $this->bas - 52;
        }

        $parRang = $nombre <= 6 ? $nombre : (int) ceil($nombre / ceil($nombre / 6));
        $rangs = (int) ceil($nombre / $parRang);
        $rang = $rangs > 2 ? 58 : ($rangs > 1 ? 68 : 84);
        $haut = $this->bas - 46 - $rangs * $rang - 16;
        $this->rect(self::MARGE, $haut, $largeur, $rangs * $rang + 16, Gd::BLANC, 18);
        $this->logosPartenaires(self::MARGE + 14, $haut + 8, $largeur - 28, $rang, $parRang);

        return $haut - 34;
    }

    protected function logosPartenaires(float $x, float $y, float $largeur, float $hRang, int $parRang, bool $cartes = false): void
    {
        $case = $largeur / $parRang;

        foreach ($this->partenaires->values()->chunk($parRang) as $rang => $groupe) {
            $depart = $x + ($largeur - $case * $groupe->count()) / 2;

            foreach ($groupe->values() as $i => $partenaire) {
                $cx = $depart + $i * $case;
                $cy = $y + $rang * $hRang;

                if ($cartes) {
                    $this->fondDeCarte($cx + 10, $cy + 10, $case - 20, $hRang - 20);
                }

                $marge = $cartes ? 32 : 10;

                if ($logo = Gd::charger($partenaire->logo)) {
                    $this->centrer($logo, $cx + $marge, $cy + $marge, $case - 2 * $marge, $hRang - 2 * $marge);

                    continue;
                }

                $lignes = Gd::lignes($partenaire->nom, $this->u($cartes ? 26 : 17), 800, $this->u($case - 2 * $marge), 2);

                foreach ($lignes as $n => $ligne) {
                    $pas = $cartes ? 36 : 23;
                    $this->ligne($ligne, $cartes ? 26 : 17, 10, 800, $this->palette->sombre, $cx + $case / 2, $cy + $hRang / 2 + ($cartes ? 12 : 8) + ($n - (count($lignes) - 1) / 2) * $pas, $case - 2 * $marge, 'c');
                }
            }
        }
    }

    /**
     * Carte blanche d'un partenaire : son logo garde ses couleurs.
     */
    protected function fondDeCarte(float $x, float $y, float $l, float $h): void
    {
        $this->rect($x, $y, $l, $h, Gd::BLANC, 22);
    }

    /**
     * Grain léger et commun : photo et couleurs semblent venir de la même image.
     */
    private function grain(): void
    {
        $cote = 220;
        $motif = Gd::toile($cote, $cote);
        imagealphablending($motif, false);
        mt_srand(7);

        for ($y = 0; $y < $cote; $y++) {
            for ($x = 0; $x < $cote; $x++) {
                $ton = mt_rand(0, 1) * 255;
                imagesetpixel($motif, $x, $y, (mt_rand(122, 127) << 24) | ($ton << 16) | ($ton << 8) | $ton);
            }
        }

        mt_srand();

        for ($y = 0; $y < imagesy($this->im); $y += $cote) {
            for ($x = 0; $x < imagesx($this->im); $x += $cote) {
                imagecopy($this->im, $motif, $x, $y, 0, 0, $cote, $cote);
            }
        }
    }
}
