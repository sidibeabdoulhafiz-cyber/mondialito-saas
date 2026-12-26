<?php

namespace App\Support\Visuels;

use App\Enums\StatutRencontre;
use App\Models\Organisation;
use App\Models\Poule;
use App\Models\Rencontre;
use App\Models\Tournoi;
use App\Support\Filigrane;
use App\Support\Gd;
use App\Support\Marque;
use App\Support\PdfImages;
use GdImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Affiche « Calendrier des matchs de poules » (repris de Mondialito Sports) aux couleurs de l'organisation, format A4
 * (1240 × 1754), en une ou plusieurs pages selon le nombre de matchs. En image (JPEG) et en PDF.
 */
final class AfficheCalendrier
{
    public const L = 1240;

    public const H = 1754;

    private const VERSION = 1;

    private const HAUT_CORPS = 350;

    private const BAS_CORPS = 1630;

    private const H_POULE = 74;

    private const H_LIGNE = 84;

    private const GRIS = [110, 116, 140];

    /**
     * Matchs de poule publiés, groupés par poule, triés par date.
     *
     * @return Collection<string, Collection<int, Rencontre>>
     */
    public static function matchs(Tournoi $tournoi, ?Poule $poule = null): Collection
    {
        return $tournoi->rencontres()->publies()->dePoule()->with(['equipeDomicile', 'equipeExterieur', 'poule'])
            ->when($poule, fn ($query) => $query->where('poule_id', $poule->id))
            ->reorder()->orderByRaw('date_heure is null')->orderBy('date_heure')->orderBy('numero')->get()
            ->groupBy(fn (Rencontre $rencontre): string => $rencontre->poule?->nom ?? 'Poule')->sortKeys();
    }

    /**
     * Chemins des pages JPEG (créées au besoin), vide si GD n'est pas disponible.
     *
     * @return list<string>
     */
    public static function pages(Tournoi $tournoi, ?Poule $poule = null): array
    {
        $groupes = self::matchs($tournoi, $poule);
        $organisation = Marque::pour($tournoi->organisation, $tournoi);
        $tournoi = (clone $tournoi)->setRelation('organisation', $organisation);
        $empreinte = substr(md5(implode('|', [self::VERSION, $tournoi->nom, $tournoi->updated_at, Filigrane::pour($organisation), $organisation?->couleur, $organisation?->logo, $organisation?->nom,
            $groupes->flatten()->map(fn (Rencontre $r): string => $r->id.':'.$r->updated_at.':'.$r->equipeDomicile?->nom.':'.$r->equipeExterieur?->nom.':'.$r->equipeDomicile?->logo.':'.$r->equipeExterieur?->logo)->implode(',')])), 0, 12);
        $dossier = Storage::disk('local')->path('visuels');
        $prefixe = 'calendrier-'.$tournoi->id.'-'.($poule?->id ?? 'tout').'-';
        $existants = glob($dossier.'/'.$prefixe.$empreinte.'-*.jpg') ?: [];

        if ($existants) {
            natsort($existants);

            return array_values($existants);
        }

        if (! Gd::disponible()) {
            return [];
        }

        File::ensureDirectoryExists($dossier);

        foreach (glob($dossier.'/'.$prefixe.'*') ?: [] as $ancien) {
            @unlink($ancien);
        }

        $chemins = [];

        foreach (self::dessiner($tournoi, $poule, $groupes) as $i => $image) {
            $chemins[] = $chemin = $dossier.'/'.$prefixe.$empreinte.'-'.($i + 1).'.jpg';
            file_put_contents($chemin, Gd::jpeg($image, 86));
        }

        return $chemins;
    }

    public static function pdf(Tournoi $tournoi, ?Poule $poule = null): ?string
    {
        $pages = self::pages($tournoi, $poule);

        return $pages ? PdfImages::depuisJpegs(array_map('file_get_contents', $pages), titre: 'Calendrier des poules - '.$tournoi->nom) : null;
    }

    public static function nomFichier(Tournoi $tournoi, ?Poule $poule = null): string
    {
        return 'calendrier-'.Str::slug($tournoi->nom).($poule ? '-'.Str::slug($poule->nom) : '');
    }

    /**
     * @param  Collection<string, Collection<int, Rencontre>>  $groupes
     * @return list<GdImage>
     */
    private static function dessiner(Tournoi $tournoi, ?Poule $poule, Collection $groupes): array
    {
        [$couleur, $sombre] = [Gd::rgb(Marque::couleur($tournoi->organisation)), Gd::sombre(Gd::rgb(Marque::couleur($tournoi->organisation)))];
        $pages = [];
        $image = null;
        $y = 0;
        $nouvellePage = function () use (&$pages, &$image, &$y, $tournoi, $poule, $couleur, $sombre): void {
            $image = self::page($tournoi, $poule, $couleur, $sombre);
            $pages[] = $image;
            $y = self::HAUT_CORPS;
        };
        $nouvellePage();

        if ($groupes->isEmpty()) {
            Gd::texte($image, 'Le calendrier sera publié très bientôt.', 36, 700, $sombre, (int) (self::L / 2), 800, 'c');
        }

        foreach ($groupes as $nom => $matchs) {
            // Une poule ne commence pas en bas de page : il faut sa ligne de titre et au moins 2 matchs.
            if ($y + self::H_POULE + 2 * self::H_LIGNE > self::BAS_CORPS) {
                $nouvellePage();
            }

            self::titrePoule($image, $nom, $y, $couleur);
            $y += self::H_POULE;

            foreach ($matchs->values() as $i => $rencontre) {
                if ($y + self::H_LIGNE > self::BAS_CORPS) {
                    $nouvellePage();
                    self::titrePoule($image, $nom.' (suite)', $y, $couleur);
                    $y += self::H_POULE;
                }

                self::ligne($image, $rencontre, $y, $i % 2 === 0, $couleur, $sombre);
                $y += self::H_LIGNE;
            }

            $y += 22;
        }

        if (count($pages) > 1) {
            foreach ($pages as $i => $page) {
                Gd::texte($page, 'Page '.($i + 1).' / '.count($pages), 20, 700, Gd::BLANC, self::L - 70, self::H - 44, 'd', 0.8);
            }
        }

        return $pages;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $couleur
     * @param  array{0: int, 1: int, 2: int}  $sombre
     */
    private static function page(Tournoi $tournoi, ?Poule $poule, array $couleur, array $sombre): GdImage
    {
        $organisation = $tournoi->organisation;
        $im = Gd::toile(self::L, self::H);
        imagefilledrectangle($im, 0, 0, self::L, self::H, Gd::c($im, Gd::BLANC));

        // En-tête aux couleurs de l'organisation
        $haut = Gd::toile(self::L, 310);
        Gd::fondCouleur($haut, $couleur);
        imagecopy($im, $haut, 0, 0, 0, 0, self::L, 310);
        self::logo($im, $organisation, 70, 44, 78);
        Gd::pastille($im, $poule ? 'CALENDRIER · '.mb_strtoupper($poule->nom) : 'CALENDRIER DES MATCHS DE POULES', 20, 800, Gd::BLANC, $sombre, self::L - 70, 58, 'd');
        Gd::texte($im, $tournoi->nom, Gd::ajuster($tournoi->nom, self::L - 140, 64, 36, 800), 800, Gd::BLANC, 70, 212);
        $dates = $tournoi->date_debut ? 'Du '.$tournoi->date_debut->translatedFormat('j F').($tournoi->date_fin ? ' au '.$tournoi->date_fin->translatedFormat('j F Y') : '') : null;
        Gd::texte($im, collect([$dates, $tournoi->lieu])->filter()->implode('  ·  '), 28, 700, Gd::BLANC, 70, 264, 'g', 0.9);
        imagefilledrectangle($im, 0, 310, self::L, 318, Gd::c($im, $sombre));

        // Pied de page
        imagefilledrectangle($im, 0, self::H - 90, self::L, self::H, Gd::c($im, $sombre));
        Gd::texte($im, 'Scores, classements et changements d’horaire en direct sur', 22, 500, Gd::BLANC, 70, self::H - 54, 'g', 0.85);
        Gd::texte($im, ($organisation?->slug ? $organisation->slug.'.' : '').config('app.domaine'), 26, 800, Gd::BLANC, 70, self::H - 20);
        Filigrane::surImage($im, $organisation, 20, Gd::BLANC, self::L - 70, self::H - 18, 'd');

        return $im;
    }

    private static function logo(GdImage $im, ?Organisation $organisation, int $x, int $y, int $hauteur): void
    {
        $source = Gd::charger($organisation?->logo);

        if (! $source) {
            Gd::texte($im, Str::limit($organisation?->nom ?? '', 40), (int) ($hauteur * 0.4), 800, Gd::BLANC, $x, $y + (int) ($hauteur * 0.6));

            return;
        }

        $largeur = (int) (imagesx($source) * $hauteur / imagesy($source));
        imagecopyresampled($im, $source, $x, $y, 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $couleur
     */
    private static function titrePoule(GdImage $im, string $nom, int $y, array $couleur): void
    {
        Gd::pastille($im, mb_strtoupper($nom), 24, 800, $couleur, Gd::BLANC, 70, $y + 8);
        imagefilledrectangle($im, 70, $y + 64, self::L - 70, $y + 65, Gd::c($im, [220, 225, 240]));
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $couleur
     * @param  array{0: int, 1: int, 2: int}  $sombre
     */
    private static function ligne(GdImage $im, Rencontre $rencontre, int $y, bool $fonce, array $couleur, array $sombre): void
    {
        $cy = $y + (int) (self::H_LIGNE / 2) - 4;

        if ($fonce) {
            Gd::rectArrondi($im, 60, $y + 2, self::L - 120, self::H_LIGNE - 8, 18, Gd::c($im, Gd::melange(Gd::BLANC, $couleur, 0.06)));
        }

        if ($rencontre->date_heure) {
            Gd::texte($im, mb_strtoupper(str_replace('.', '', $rencontre->date_heure->translatedFormat('D j M'))), 20, 800, $sombre, 86, $cy - 4);
            Gd::texte($im, $rencontre->date_heure->format('H\hi'), 26, 800, $couleur, 86, $cy + 28);
        } else {
            Gd::texte($im, 'DATE', 20, 800, self::GRIS, 86, $cy - 4);
            Gd::texte($im, 'à venir', 24, 700, self::GRIS, 86, $cy + 26);
        }

        $centre = 700;
        $domicile = $rencontre->equipeDomicile;
        $exterieur = $rencontre->equipeExterieur;
        Gd::rond($im, $domicile?->logo, $domicile?->nom ?? '?', $centre - 70, $cy, 46, $couleur);
        Gd::rond($im, $exterieur?->logo, $exterieur?->nom ?? '?', $centre + 70, $cy, 46, $couleur);
        $milieu = $rencontre->statut === StatutRencontre::Termine && $rencontre->score_domicile !== null ? $rencontre->score_domicile.'-'.$rencontre->score_exterieur : 'VS';
        Gd::texte($im, $milieu, $milieu === 'VS' ? 20 : 26, 800, $milieu === 'VS' ? self::GRIS : $sombre, $centre, $cy + 9, 'c');

        foreach ([[$domicile, $centre - 110, 'd', $centre - 110 - 300], [$exterieur, $centre + 110, 'g', self::L - 86 - ($centre + 110)]] as [$equipe, $x, $ancre, $largeur]) {
            $nom = $equipe?->nom ?? 'À déterminer';
            $taille = Gd::ajuster($nom, $largeur, 28, 18, 700);
            $nom = Gd::lignes($nom, $taille, 700, $largeur, 1)[0] ?? $nom;
            Gd::texte($im, $nom, $taille, 700, $equipe ? $sombre : self::GRIS, $x, $cy + 10, $ancre);
        }

        if ($rencontre->terrain) {
            Gd::texte($im, Str::limit($rencontre->terrain, 34), 15, 500, self::GRIS, $centre + 110, $cy + 34);
        }
    }
}
