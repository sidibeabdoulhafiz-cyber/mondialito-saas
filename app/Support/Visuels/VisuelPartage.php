<?php

namespace App\Support\Visuels;

use App\Enums\StatutRencontre;
use App\Models\Actualite;
use App\Models\Organisation;
use App\Models\Rencontre;
use App\Support\Filigrane;
use App\Support\Gd;
use App\Support\Marque;
use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Visuels de partage (repris de Mondialito Sports : VisuelPartage), aux couleurs de l'organisation :
 * - « lien »    1200 × 630  : miniature affichée par WhatsApp, Facebook, X… quand on partage la page ;
 * - « affiche » 1080 × 1350 : visuel prêt à publier (statut WhatsApp, Facebook, Instagram), à télécharger.
 * Mis en cache sur le disque et refaits dès que le match (score, date, équipes…) change.
 */
final class VisuelPartage
{
    public const FORMATS = ['lien' => [1200, 630], 'affiche' => [1080, 1350]];

    private const VERSION = 2;   // 2 : buteurs sur l'affiche du match (repris de Mondialito Sports : ResumeMatch)

    /**
     * Chemin du fichier JPEG (créé au besoin), ou null si GD n'est pas disponible.
     */
    public static function match(Rencontre $rencontre, string $format = 'lien'): ?string
    {
        abort_unless(isset(self::FORMATS[$format]), 404);

        if (! Gd::disponible()) {
            return null;
        }

        $rencontre->loadMissing(['equipeDomicile', 'equipeExterieur', 'tournoi', 'poule', 'organisation']);
        $rencontre = (clone $rencontre)->setRelation('organisation', Marque::pour($rencontre->organisation, $rencontre->tournoi));
        $empreinte = md5(implode('|', [self::VERSION, $rencontre->updated_at, $rencontre->score(), $rencontre->buts()->count().'-'.$rencontre->buts()->max('updated_at'), $rencontre->statut->value, $rencontre->date_heure, $rencontre->terrain,
            $rencontre->equipeDomicile?->nom, $rencontre->equipeExterieur?->nom, $rencontre->equipeDomicile?->logo, $rencontre->equipeExterieur?->logo, $rencontre->tournoi?->nom,
            Filigrane::pour($rencontre->organisation), $rencontre->organisation?->couleur, $rencontre->organisation?->logo, $rencontre->organisation?->nom]));

        $dossier = Storage::disk('local')->path('visuels');
        $base = 'match-'.$rencontre->ulid.'-'.$format;
        $chemin = $dossier.'/'.$base.'-'.substr($empreinte, 0, 12).'.jpg';

        if (! is_file($chemin)) {
            File::ensureDirectoryExists($dossier);

            foreach (glob($dossier.'/'.$base.'-*.jpg') ?: [] as $ancien) {
                @unlink($ancien);
            }

            file_put_contents($chemin, Gd::jpeg($format === 'affiche' ? self::afficheMatch($rencontre) : self::lienMatch($rencontre)));
        }

        return $chemin;
    }

    /**
     * Visuel d'un article (repris de Mondialito Sports) : « lien » pour la miniature, « affiche » à publier.
     */
    public static function actualite(Actualite $actualite, string $format = 'lien'): ?string
    {
        abort_unless(isset(self::FORMATS[$format]), 404);

        if (! Gd::disponible()) {
            return null;
        }

        $actualite->loadMissing(['organisation', 'tournoi']);
        $actualite = (clone $actualite)->setRelation('organisation', Marque::pour($actualite->organisation, $actualite->tournoi));
        $organisation = $actualite->organisation;
        $empreinte = md5(implode('|', [self::VERSION, $actualite->titre, $actualite->categorie, $actualite->image, $actualite->published_at, $actualite->updated_at,
            Filigrane::pour($organisation), $organisation?->couleur, $organisation?->logo, $organisation?->nom]));
        $dossier = Storage::disk('local')->path('visuels');
        $base = 'actualite-'.$actualite->id.'-'.$format;
        $chemin = $dossier.'/'.$base.'-'.substr($empreinte, 0, 12).'.jpg';

        if (! is_file($chemin)) {
            File::ensureDirectoryExists($dossier);

            foreach (glob($dossier.'/'.$base.'-*.jpg') ?: [] as $ancien) {
                @unlink($ancien);
            }

            file_put_contents($chemin, Gd::jpeg($format === 'affiche' ? self::afficheActualite($actualite) : self::lienActualite($actualite)));
        }

        return $chemin;
    }

    /**
     * Ce qui s'affiche au centre : le score (match joué) ou l'heure (match à venir).
     *
     * @return array{grand: string, petit: string, direct: bool}
     */
    private static function centre(Rencontre $rencontre): array
    {
        $joue = in_array($rencontre->statut, [StatutRencontre::Termine, StatutRencontre::EnCours], true) && $rencontre->score_domicile !== null;

        if ($joue) {
            $tirs = $rencontre->tab_domicile !== null && $rencontre->tab_exterieur !== null ? ' · Tirs au but '.$rencontre->tab_domicile.'-'.$rencontre->tab_exterieur : '';
            $direct = $rencontre->statut === StatutRencontre::EnCours;

            return ['grand' => $rencontre->score_domicile.' – '.$rencontre->score_exterieur,
                'petit' => $direct ? 'EN DIRECT' : ($rencontre->texteForfait() ?? 'Fin du match'.$tirs), 'direct' => $direct];
        }

        if ($rencontre->date_heure) {
            return ['grand' => $rencontre->date_heure->format('H\hi'), 'petit' => ucfirst($rencontre->date_heure->translatedFormat('l j F')), 'direct' => false];
        }

        return ['grand' => 'VS', 'petit' => 'Date à venir', 'direct' => false];
    }

    /**
     * @return array{0: array{0: int, 1: int, 2: int}, 1: array{0: int, 1: int, 2: int}}
     */
    private static function couleurs(?Organisation $organisation): array
    {
        $couleur = Gd::rgb(Marque::couleur($organisation));

        return [$couleur, Gd::sombre($couleur)];
    }

    private static function logo(GdImage $im, ?Organisation $organisation, int $x, int $y, int $hauteur, bool $centre = false): void
    {
        $source = Gd::charger($organisation?->logo);

        if (! $source) {
            Gd::texte($im, Str::limit($organisation?->nom ?? '', 40), (int) ($hauteur * 0.4), 800, Gd::BLANC, $x, $y + (int) ($hauteur * 0.6), $centre ? 'c' : 'g');

            return;
        }

        $largeur = (int) (imagesx($source) * $hauteur / imagesy($source));
        imagecopyresampled($im, $source, $centre ? $x - (int) ($largeur / 2) : $x, $y, 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));
    }

    private static function nomEquipe(GdImage $im, string $nom, int $cx, int $y, int $largeur, int $max, int $min): void
    {
        $taille = Gd::ajuster($nom, $largeur, $max, $min, 800);

        foreach (Gd::lignes($nom, $taille, 800, $largeur, 2) as $i => $ligne) {
            Gd::texte($im, $ligne, $taille, 800, Gd::BLANC, $cx, $y + (int) ($i * $taille * 1.2), 'c');
        }
    }

    private static function domaine(?Organisation $organisation): string
    {
        return ($organisation?->slug ? $organisation->slug.'.' : '').config('app.domaine');
    }

    private static function lienMatch(Rencontre $rencontre): GdImage
    {
        [$l, $h] = self::FORMATS['lien'];
        $organisation = $rencontre->organisation;
        [$couleur, $sombre] = self::couleurs($organisation);
        $im = Gd::toile($l, $h);
        Gd::fondCouleur($im, $couleur);
        $domicile = $rencontre->equipeDomicile;
        $exterieur = $rencontre->equipeExterieur;

        self::logo($im, $organisation, 48, 34, 74);
        Gd::texte($im, Str::limit($rencontre->tournoi?->nom ?? '', 40), 24, 700, Gd::BLANC, $l - 48, 82, 'd', 0.85);
        Gd::pastille($im, mb_strtoupper($rencontre->libellePhase()), 22, 800, Gd::BLANC, $sombre, (int) ($l / 2), 132, 'c');

        Gd::rond($im, $domicile?->logo, $domicile?->nom ?? '?', 265, 318, 176, Gd::BLANC);
        Gd::rond($im, $exterieur?->logo, $exterieur?->nom ?? '?', $l - 265, 318, 176, Gd::BLANC);
        self::nomEquipe($im, $domicile?->nom ?? 'À déterminer', 265, 462, 380, 38, 24);
        self::nomEquipe($im, $exterieur?->nom ?? 'À déterminer', $l - 265, 462, 380, 38, 24);

        $centre = self::centre($rencontre);
        Gd::texte($im, $centre['grand'], Gd::ajuster($centre['grand'], 330, 112, 60, 800), 800, Gd::BLANC, (int) ($l / 2), 350, 'c');

        if ($centre['direct']) {
            Gd::pastille($im, $centre['petit'], 20, 800, [220, 38, 38], Gd::BLANC, (int) ($l / 2), 380, 'c');
        } else {
            Gd::texte($im, $centre['petit'], Gd::ajuster($centre['petit'], 330, 28, 18, 700), 700, Gd::BLANC, (int) ($l / 2), 405, 'c', 0.9);
        }

        imagefilledrectangle($im, 0, $h - 66, $l, $h, Gd::c($im, $sombre, 0.9));
        imagefilledrectangle($im, 0, $h - 66, $l, $h - 63, Gd::c($im, $couleur));
        Gd::texte($im, Str::limit($rencontre->terrain ?: ($organisation?->nom ?? ''), 60), 22, 500, Gd::BLANC, 48, $h - 24, 'g', 0.9);
        Gd::texte($im, self::domaine($organisation), 22, 800, Gd::BLANC, $l - 48, $h - 24, 'd');
        Filigrane::surImage($im, $organisation, 16, Gd::BLANC, (int) ($l / 2), $h - 80, 'c');

        return $im;
    }

    private static function afficheMatch(Rencontre $rencontre): GdImage
    {
        [$l, $h] = self::FORMATS['affiche'];
        $organisation = $rencontre->organisation;
        [$couleur, $sombre] = self::couleurs($organisation);
        $im = Gd::toile($l, $h);
        Gd::fondCouleur($im, $couleur);
        $domicile = $rencontre->equipeDomicile;
        $exterieur = $rencontre->equipeExterieur;
        $centre = self::centre($rencontre);
        $joue = in_array($rencontre->statut, [StatutRencontre::Termine, StatutRencontre::EnCours], true) && $rencontre->score_domicile !== null;
        $buteurs = $joue ? ResumeMatch::buteurs($rencontre) : [];
        $nbButeurs = min(5, max(0, ...array_map('count', $buteurs ?: [[]])));
        $y = $nbButeurs ? 690 - 60 - 24 * $nbButeurs : 690;

        self::logo($im, $organisation, (int) ($l / 2), 48, 96, true);
        Gd::texte($im, Str::limit($rencontre->tournoi?->nom ?? '', 44), 30, 700, Gd::BLANC, (int) ($l / 2), 200, 'c', 0.9);
        Gd::pastille($im, mb_strtoupper($rencontre->libellePhase()), 24, 800, Gd::BLANC, $sombre, (int) ($l / 2), 222, 'c');

        Gd::rond($im, $domicile?->logo, $domicile?->nom ?? '?', 220, $y, 230, Gd::BLANC);
        Gd::rond($im, $exterieur?->logo, $exterieur?->nom ?? '?', $l - 220, $y, 230, Gd::BLANC);
        self::nomEquipe($im, $domicile?->nom ?? 'À déterminer', 220, $y + 190, 390, 42, 24);
        self::nomEquipe($im, $exterieur?->nom ?? 'À déterminer', $l - 220, $y + 190, 390, 42, 24);

        $taille = Gd::ajuster($centre['grand'], 300, 130, 56, 800);
        Gd::texte($im, $centre['grand'], $taille, 800, Gd::BLANC, (int) ($l / 2), $y + (int) ($taille * 0.36), 'c');

        if ($centre['direct']) {
            Gd::pastille($im, $centre['petit'], 22, 800, [220, 38, 38], Gd::BLANC, (int) ($l / 2), $y + (int) ($taille * 0.36) + 24, 'c');
        } elseif ($rencontre->statut === StatutRencontre::Termine) {
            Gd::texte($im, $centre['petit'], Gd::ajuster($centre['petit'], 300, 30, 18, 700), 700, Gd::BLANC, (int) ($l / 2), $y + (int) ($taille * 0.36) + 50, 'c', 0.9);
        }

        // Buteurs (repris de Mondialito Sports) : carte translucide, une colonne par équipe
        if ($nbButeurs) {
            $haut = $y + 300;
            Gd::carteTranslucide($im, 60, $haut, $l - 120, 70 + $nbButeurs * 48, 28, Gd::BLANC, 12);
            Gd::pastille($im, 'BUTEURS', 18, 800, Gd::BLANC, $sombre, (int) ($l / 2), $haut - 2, 'c');

            foreach ([[$rencontre->equipe_domicile_id, 100, 'g'], [$rencontre->equipe_exterieur_id, $l - 100, 'd']] as [$id, $x, $ancre]) {
                foreach (array_slice($buteurs[$id] ?? [], 0, 5) as $i => $buteur) {
                    $yy = $haut + 70 + $i * 48;
                    Gd::texte($im, $buteur, Gd::ajuster($buteur, 400, 28, 18, 700), 700, Gd::BLANC, $ancre === 'g' ? $x + 8 : $x - 8, $yy, $ancre);
                }
            }
        }

        // Bandeau : quand et où
        imagefilledrectangle($im, 0, $h - 150, $l, $h, Gd::c($im, Gd::BLANC));
        $quand = $rencontre->date_heure ? ucfirst($rencontre->date_heure->translatedFormat('l j F')).' · '.$rencontre->date_heure->format('H\hi') : 'Date à venir';
        Gd::texte($im, $quand, Gd::ajuster($quand, $l - 120, 46, 26, 800), 800, $sombre, (int) ($l / 2), $h - 88, 'c');
        Gd::texte($im, Str::limit(($rencontre->terrain ? $rencontre->terrain.'  ·  ' : '').self::domaine($organisation), 70), 26, 700, $sombre, (int) ($l / 2), $h - 38, 'c', 0.85);
        Filigrane::surImage($im, $organisation, 20, Gd::BLANC, (int) ($l / 2), $h - 172, 'c');

        return $im;
    }

    /**
     * Titre sur plusieurs lignes, à la plus grande taille qui tient ; renvoie la position de la dernière ligne.
     *
     * @param  list<int>  $tailles
     */
    private static function titre(GdImage $im, string $titre, int $x, int $y, int $largeur, array $tailles, int $maxLignes): int
    {
        $taille = end($tailles);

        foreach ($tailles as $taille) {
            if (count(Gd::lignes($titre, $taille, 800, $largeur, 99)) <= $maxLignes) {
                break;
            }
        }

        $lignes = Gd::lignes($titre, $taille, 800, $largeur, $maxLignes);

        foreach ($lignes as $i => $ligne) {
            Gd::texte($im, $ligne, $taille, 800, Gd::BLANC, $x, $y + (int) ($i * $taille * 1.15));
        }

        return $y + (int) ((count($lignes) - 1) * $taille * 1.15);
    }

    private static function lienActualite(Actualite $actualite): GdImage
    {
        [$l, $h] = self::FORMATS['lien'];
        $organisation = $actualite->organisation;
        [$couleur, $sombre] = self::couleurs($organisation);
        $im = Gd::toile($l, $h);
        Gd::fondCouleur($im, $couleur);

        // Photo de l'article à droite (repris de Mondialito Sports)
        if ($photo = Gd::charger($actualite->image)) {
            Gd::couvrir($im, $photo, 740, 0, $l - 740, $h);
        }

        self::logo($im, $organisation, 56, 40, 64);
        Gd::pastille($im, mb_strtoupper($actualite->categorie ?: 'Actualité'), 20, 800, Gd::BLANC, $sombre, 56, 150);
        self::titre($im, $actualite->titre, 56, 262, $photo ? 640 : 1000, [58, 52, 46, 40, 36], 4);
        imagefilledrectangle($im, 56, $h - 92, 136, $h - 86, Gd::c($im, Gd::BLANC));
        Gd::texte($im, ($actualite->published_at ?? $actualite->created_at)?->translatedFormat('j F Y') ?? '', 24, 700, Gd::BLANC, 56, $h - 46, 'g', 0.85);
        Gd::texte($im, self::domaine($organisation), 22, 800, Gd::BLANC, $l - 48, $h - 46, 'd');
        Filigrane::surImage($im, $organisation, 16, Gd::BLANC, $l - 48, $h - 16, 'd');

        return $im;
    }

    private static function afficheActualite(Actualite $actualite): GdImage
    {
        [$l, $h] = self::FORMATS['affiche'];
        $organisation = $actualite->organisation;
        [$couleur, $sombre] = self::couleurs($organisation);
        $im = Gd::toile($l, $h);
        Gd::fondCouleur($im, $couleur);
        $haut = 420;

        if ($photo = Gd::charger($actualite->image)) {
            $haut = 600;
            Gd::couvrir($im, $photo, 0, 0, $l, $haut);
            Gd::voile($im, 0, 0, $l, 220, $sombre, 0.7, 0.0);
        }

        self::logo($im, $organisation, 60, 50, 80);
        Gd::pastille($im, mb_strtoupper($actualite->categorie ?: 'Actualité'), 24, 800, Gd::BLANC, $sombre, 60, $haut + 40);
        $fin = self::titre($im, $actualite->titre, 60, $haut + 190, $l - 120, [72, 64, 56, 50, 44], 5);
        Gd::texte($im, ($actualite->published_at ?? $actualite->created_at)?->translatedFormat('j F Y') ?? '', 28, 700, Gd::BLANC, 60, min($h - 130, $fin + 90), 'g', 0.85);
        imagefilledrectangle($im, 0, $h - 70, $l, $h, Gd::c($im, Gd::BLANC));
        Gd::texte($im, 'Lire l’article sur '.self::domaine($organisation), 26, 800, $sombre, (int) ($l / 2), $h - 25, 'c');
        Filigrane::surImage($im, $organisation, 18, Gd::BLANC, $l - 60, $h - 88, 'd');

        return $im;
    }
}
