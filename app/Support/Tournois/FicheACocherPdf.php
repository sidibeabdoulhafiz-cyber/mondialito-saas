<?php

namespace App\Support\Tournois;

use App\Models\Equipe;
use App\Models\FicheCochee;
use App\Models\Joueur;
use App\Models\Rencontre;
use App\Support\Filigrane;
use App\Support\Gd;
use App\Support\PdfImages;
use App\Support\QrPng;
use GdImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Fiche de match à cocher (reprise de Mondialito Sports : FicheCocheePdf) : une seule page A4 paysage, à imprimer avant le match.
 *
 * Tout ce qu'il faut pour tenir le match sans rien écrire : tournoi, édition, phase, date, lieu, arbitre, présidents,
 * entraîneurs, et pour chaque joueur des deux équipes son numéro, son nom, son poste et des cases à cocher
 * (buts, dont penalty, contre son camp, carton jaune, deuxième jaune, rouge).
 *
 * Quatre repères noirs dans les coins et un QR code permettent ensuite de relire la photo de la fiche remplie
 * (VerifierFiche) : la position de chaque case est gardée avec l'impression (FicheCochee).
 */
final class FicheACocherPdf
{
    public const W = 2339;   // A4 paysage à 200 points par pouce

    public const H = 1654;

    public const MARQUEUR = 44;

    public const MAX_LIGNES = 24;

    public const BUTS = 5;

    private const NAVY = [0, 10, 103];

    private const GRIS = [95, 102, 125];

    private const ENCRE = [20, 24, 40];

    private const TRAIT = [170, 178, 200];

    /** Sortie : [pdf binaire, FicheCochee] ou null si GD est absent. */
    public function generer(Rencontre $f, ?int $parId = null): ?array
    {
        if (! Gd::disponible()) {
            return null;
        }
        $f->loadMissing(['tournoi.organisation', 'poule', 'equipeDomicile.president', 'equipeExterieur.president', 'arbitre']);
        $cases = [];
        $im = $this->dessiner($f, $cases, '________');
        $layout = ['version' => 1, 'w' => self::W, 'h' => self::H, 'marqueur' => self::MARQUEUR, 'marqueurs' => $this->centresMarqueurs(), 'cases' => $cases];
        // Même fiche (mêmes joueurs, mêmes cases) : même code, pas de nouvel enregistrement
        $empreinte = substr(md5(json_encode($layout)), 0, 16);
        $fiche = FicheCochee::query()->where('rencontre_id', $f->id)->get()->first(fn ($x) => ($x->layout['empreinte'] ?? null) === $empreinte);
        if (! $fiche) {
            $fiche = new FicheCochee;
            $fiche->forceFill(['rencontre_id' => $f->id, 'code' => strtoupper(Str::random(8)), 'layout' => $layout + ['empreinte' => $empreinte], 'cree_par' => $parId])->save();
        }
        // Le QR code porte le code de cette impression : on redessine avec lui (les cases ne bougent pas).
        // La première image est libérée avant : chacune pèse une quinzaine de Mo en mémoire.
        unset($im);
        $cases = [];
        $im = $this->dessiner($f, $cases, $fiche->code);

        return [PdfImages::depuisJpegs([Gd::jpeg($im, 92)], 841.89, 595.28, 'Fiche de match - '.$this->affiche($f)), $fiche];
    }

    public function nomFichier(Rencontre $f): string
    {
        return 'fiche-de-match-'.($f->numero ? $f->numero.'-' : '').Str::slug($this->affiche($f));
    }

    private function affiche(Rencontre $f): string
    {
        return ($f->equipeDomicile?->nom ?? 'À déterminer').' - '.($f->equipeExterieur?->nom ?? 'À déterminer');
    }

    /** Centres des quatre repères : haut gauche, haut droite, bas gauche, bas droite. */
    public function centresMarqueurs(): array
    {
        $m = 40 + self::MARQUEUR / 2;

        return [[$m, $m], [self::W - $m, $m], [$m, self::H - $m], [self::W - $m, self::H - $m]];
    }

    /** @return Collection<int, Joueur> */
    public function joueurs(Rencontre $f, ?Equipe $e): Collection
    {
        if (! $e) {
            return collect();
        }

        return Joueur::query()->where('equipe_id', $e->id)->actifs()->orderByRaw('numero is null')->orderBy('numero')->orderBy('nom')->get();
    }

    private function dessiner(Rencontre $f, array &$cases, string $code): GdImage
    {
        $im = imagecreatetruecolor(self::W, self::H);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagealphablending($im, true);
        $noir = imagecolorallocate($im, 0, 0, 0);
        foreach ($this->centresMarqueurs() as [$cx, $cy]) {
            $d = self::MARQUEUR / 2;
            imagefilledrectangle($im, $cx - $d, $cy - $d, $cx + $d - 1, $cy + $d - 1, $noir);
        }

        // En-tête
        // En attendant la charte : le nom de l'organisation à la place du logo.
        $organisation = (string) $f->tournoi?->organisation?->nom;
        Gd::texte($im, $organisation, Gd::ajuster($organisation, 330, 26, 14, 800), 800, self::NAVY, 110, 96);
        $t = $f->tournoi;
        $titre = trim(($t?->nom ?? 'Tournoi').($t?->numero_edition ? ' · '.$t->numero_edition.'e édition' : ''));
        Gd::texte($im, $titre, Gd::ajuster($titre, 1300, 36, 22, 800), 800, self::NAVY, (int) (self::W / 2), 82, 'c');
        $sous = collect([mb_strtoupper('Fiche de match'), $f->poule?->nom ?? $f->libellePhase(), 'Match n° '.($f->numero ?: $f->id)])->filter()->implode('   ·   ');
        Gd::texte($im, $sous, 20, 700, self::GRIS, (int) (self::W / 2), 118, 'c');
        $infos = collect([
            $f->date_heure ? ucfirst($f->date_heure->translatedFormat('l j F Y')).' à '.$f->date_heure->format('H\hi') : 'Date : ____________',
            $f->terrain ? 'Lieu : '.$f->terrain : 'Lieu : ______________',
            'Arbitre : '.($f->arbitre ? $f->arbitre->nomComplet() : '______________'),
        ])->filter()->implode('     ');
        Gd::texte($im, $infos, Gd::ajuster($infos, 1500, 20, 14, 500), 500, self::ENCRE, (int) (self::W / 2), 154, 'c');
        // QR code de cette impression (relu sur la photo)
        $png = QrPng::donnees('MSFICHE:'.$code, 150);
        if ($png && ($qr = @imagecreatefromstring($png))) {
            imagecopy($im, $qr, self::W - 110 - 150, 30, 0, 0, imagesx($qr), imagesy($qr));
        }
        Gd::texte($im, $code, 13, 700, self::GRIS, self::W - 110 - 75, 190, 'c');

        // Score à la main
        $y = 200;
        $cx = (int) (self::W / 2);
        $this->boite($im, $cx - 170, $y, 120, 70);
        $this->boite($im, $cx + 50, $y, 120, 70);
        Gd::texte($im, '–', 40, 800, self::NAVY, $cx, $y + 50, 'c');
        Gd::texte($im, 'SCORE', 14, 800, self::GRIS, $cx - 110, $y - 6, 'c');
        Gd::texte($im, 'TAB', 16, 800, self::GRIS, $cx + 200, $y + 44);
        $this->boite($im, $cx + 250, $y + 12, 56, 46);
        Gd::texte($im, '–', 22, 800, self::GRIS, $cx + 320, $y + 44, 'c');
        $this->boite($im, $cx + 334, $y + 12, 56, 46);
        $nomA = $f->equipeDomicile?->nom ?? 'À déterminer';
        $nomB = $f->equipeExterieur?->nom ?? 'À déterminer';
        Gd::texte($im, $nomA, Gd::ajuster($nomA, 640, 34, 18, 800), 800, self::NAVY, $cx - 260, $y + 48, 'd');
        Gd::texte($im, $nomB, Gd::ajuster($nomB, 640, 34, 18, 800), 800, self::NAVY, $cx + 420, $y + 48);

        // Deux équipes
        $haut = 300;
        $bas = self::H - 175;
        $gap = 30;
        $colW = (int) ((self::W - 120 - $gap) / 2);
        $equipes = [[$f->equipeDomicile, 60], [$f->equipeExterieur, 60 + $colW + $gap]];
        $listes = array_map(fn ($e) => $this->joueurs($f, $e[0]), $equipes);
        // Espacement selon l'effectif le plus long : peu de joueurs = lignes hautes, gros caractères, grandes cases
        $lignes = max(8, min(self::MAX_LIGNES, max(array_map(fn ($l) => $l->count(), $listes))));
        $hLigne = (int) min(86, floor(($bas - ($haut + 112)) / $lignes));
        $b = (int) max(22, min(34, $hLigne - 18));
        foreach ($equipes as $i => [$e, $x0]) {
            $this->colonne($im, $f, $e, $listes[$i], $x0, $haut, $colW, $hLigne, $b, $lignes, $cases);
        }

        // Pied : légende et signatures
        $legende = 'Une case cochée = 1 but.  PÉN : parmi ces buts, ceux marqués sur penalty.  CSC : but contre son camp (compté pour l’adversaire).  J : jaune · 2J : deuxième jaune · R : rouge.  Cochez franchement (une croix X) au stylo foncé, sans déborder.';
        Gd::texte($im, $legende, Gd::ajuster($legende, self::W - 260, 16, 12, 500), 500, self::GRIS, 110, $bas + 28);
        $roles = ['Arbitre', 'Président / capitaine — '.$nomA, 'Président / capitaine — '.$nomB];
        $l = (int) ((self::W - 220 - 2 * 30) / 3);
        foreach ($roles as $k => $r) {
            $x = 110 + $k * ($l + 30);
            Gd::rectArrondi($im, $x, $bas + 46, $l, 82, 10, Gd::c($im, self::TRAIT));
            Gd::rectArrondi($im, $x + 2, $bas + 48, $l - 4, 78, 8, Gd::c($im, [255, 255, 255]));
            Gd::texte($im, $r, Gd::ajuster($r, $l - 30, 15, 11, 700), 700, self::GRIS, $x + 14, $bas + 72);
        }

        // Entre les repères du bas, loin des cases lues sur la photo.
        Filigrane::surImage($im, $f->tournoi?->organisation, 13, self::GRIS, (int) (self::W / 2), $bas + 150, 'c');

        return $im;
    }

    private function boite(GdImage $im, int $x, int $y, int $l, int $h): void
    {
        Gd::rectArrondi($im, $x, $y, $l, $h, 10, Gd::c($im, self::NAVY));
        Gd::rectArrondi($im, $x + 3, $y + 3, $l - 6, $h - 6, 8, Gd::c($im, [255, 255, 255]));
    }

    private function colonne(GdImage $im, Rencontre $f, ?Equipe $e, Collection $joueurs, int $x0, int $y, int $w, int $hLigne, int $b, int $lignes, array &$cases): void
    {
        $nom = $e?->nom ?? 'À déterminer';
        Gd::texte($im, $nom, Gd::ajuster($nom, $w - 20, 30, 18, 800), 800, self::NAVY, $x0, $y + 34);
        $staff = collect([$e?->president ? 'Président : '.$e->president->name : null, $e?->entraineur ? 'Entraîneur : '.$e->entraineur : null])->filter()->implode('   ·   ');
        Gd::texte($im, $staff ?: 'Président : ______________   ·   Entraîneur : ______________', 16, 500, self::GRIS, $x0, $y + 62);
        $y += 76;
        imagefilledrectangle($im, $x0, $y, $x0 + $w, $y + 3, Gd::c($im, self::NAVY));
        $y += 3;

        // Colonnes des cases, calées à droite ; poste juste avant ; le nom prend toute la place qui reste
        $pas = $b + 8;
        $largeurCases = 11 * $pas + 46;
        $xButs = $x0 + $w - $largeurCases - 6;
        $xLic = $xButs - 200;
        $largeurNom = $xLic - ($x0 + 64) - 20;
        $groupes = [['BUTS', 'buts', self::BUTS, $xButs]];
        $groupes[] = ['PÉN', 'pen', 2, $xButs + self::BUTS * $pas + 14];
        $groupes[] = ['CSC', 'csc', 1, $groupes[1][3] + 2 * $pas + 14];
        $xc = $groupes[2][3] + $pas + 18;
        $groupes[] = ['J', 'j', 1, $xc];
        $groupes[] = ['2J', 'j2', 1, $xc + $pas];
        $groupes[] = ['R', 'r', 1, $xc + 2 * $pas];
        foreach ([['N°', $x0 + 8], ['JOUEUR', $x0 + 64], ['POSTE', $xLic]] as [$t, $tx]) {
            Gd::texte($im, $t, 14, 800, self::GRIS, $tx, $y + 24);
        }
        foreach ($groupes as [$t, , $n, $gx]) {
            Gd::texte($im, $t, 14, 800, self::GRIS, $gx + (int) (($n * $pas - 8) / 2), $y + 24, 'c');
        }
        $y += 33;
        $tNom = (int) max(14, min(26, round($hLigne * 0.4)));
        $tLic = (int) max(11, min(18, round($hLigne * 0.3)));

        foreach (range(0, $lignes - 1) as $i) {
            $ligne = $joueurs[$i] ?? null;
            if ($i % 2 === 0) {
                imagefilledrectangle($im, $x0, $y, $x0 + $w, $y + $hLigne - 1, Gd::c($im, [248, 249, 252]));
            }
            $cy = $y + (int) ($hLigne / 2);
            if ($ligne) {
                $j = $ligne;
                Gd::texte($im, $j->numero !== null ? (string) $j->numero : '–', $tNom, 800, self::NAVY, $x0 + 26, $cy + (int) ($tNom * 0.36), 'c');
                // NOM et premier prénom : lisible même quand l'effectif est long
                $nomJ = trim(mb_strtoupper((string) $j->nom).' '.(explode(' ', trim((string) $j->prenom))[0] ?? ''));
                $tt = Gd::ajuster($nomJ, $largeurNom, $tNom, 14, 700);
                Gd::texte($im, Gd::lignes($nomJ, $tt, 700, $largeurNom, 1)[0] ?? $nomJ, $tt, 700, self::ENCRE, $x0 + 64, $cy + (int) ($tt * 0.36));
                $poste = (string) $j->poste?->getLabel();
                Gd::texte($im, $poste, Gd::ajuster($poste, 190, $tLic, 11, 500), 500, self::GRIS, $xLic, $cy + (int) ($tLic * 0.36));
                foreach ($groupes as [, $k, $n, $gx]) {
                    for ($c = 0; $c < $n; $c++) {
                        $bx = $gx + $c * $pas;
                        $by = $cy - (int) ($b / 2);
                        imagesetthickness($im, 2);
                        imagerectangle($im, $bx, $by, $bx + $b, $by + $b, Gd::c($im, in_array($k, ['j', 'j2'], true) ? [180, 140, 0] : ($k === 'r' ? [185, 28, 28] : self::NAVY)));
                        imagesetthickness($im, 1);
                        $cases[] = ['j' => $j->id, 'e' => $e->id, 'k' => $k, 'x' => $bx, 'y' => $by, 's' => $b];
                    }
                }
            }
            imageline($im, $x0, $y + $hLigne - 1, $x0 + $w, $y + $hLigne - 1, Gd::c($im, [232, 235, 243]));
            $y += $hLigne;
        }
        if ($joueurs->count() > $lignes) {
            Gd::texte($im, '+ '.($joueurs->count() - $lignes).' joueur(s) non listé(s) : feuille complète en PDF.', 14, 500, self::GRIS, $x0 + 8, $y + 20);
        } elseif ($joueurs->isEmpty()) {
            Gd::texte($im, $e ? 'Aucun joueur dans l’effectif.' : 'Équipe pas encore connue.', 18, 500, self::GRIS, $x0 + 64, $y - (int) ($lignes * $hLigne / 2));
        }
    }
}
