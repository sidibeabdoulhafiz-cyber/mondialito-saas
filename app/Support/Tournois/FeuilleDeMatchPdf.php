<?php

namespace App\Support\Tournois;

use App\Enums\StatutLicence;
use App\Enums\StatutRencontre;
use App\Enums\TypeBut;
use App\Enums\TypeCarton;
use App\Models\Equipe;
use App\Models\EvenementRencontre;
use App\Models\Joueur;
use App\Models\Licence;
use App\Models\Rencontre;
use App\Support\Filigrane;
use App\Support\Gd;
use App\Support\PdfImages;
use App\Support\QrPng;
use GdImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Feuille de match imprimable (reprise de Mondialito Sports : FeuilleMatchPdf) : fond blanc, A4, 3 pages,
 * uniquement des données réelles.
 *
 *  1. Feuille de match : les deux équipes en colonnes (jusqu'à 20 joueurs chacune) avec numéro, nom, licence et QR code de la
 *     licence (lu par « Contrôle des entrées ») ; score ; signatures. Sans licences dans le tournoi, le poste les remplace.
 *  2. Contrôle des joueurs : statut de chaque licence, cases « présent » et « identité vérifiée ».
 *  3. Rapport des officiels : buts, cartons, remplacements, incidents (déjà saisis s'il y en a, sinon lignes vides),
 *     rapport de l'arbitre, rapport du commissaire, signatures.
 *
 * Aucune donnée privée : ni téléphone, ni e-mail, ni date de naissance.
 */
final class FeuilleDeMatchPdf
{
    public const L = 1654;   // A4 à 200 points par pouce

    public const H = 2339;

    public const MAX_JOUEURS = 20;

    private const M = 90;           // marge

    private const NAVY = [0, 10, 103];

    private const GRIS = [95, 102, 125];

    private const TRAIT = [190, 196, 214];

    public static function pdf(Rencontre $rencontre): ?string
    {
        if (! Gd::disponible()) {
            return null;
        }

        $rencontre->loadMissing(['tournoi.organisation', 'poule', 'equipeDomicile', 'equipeExterieur', 'arbitre']);
        // Une page à la fois : chaque image pleine page pèse une quinzaine de Mo en mémoire avant compression.
        $pages = [];
        foreach (['pageFeuille', 'pageControle', 'pageRapport'] as $page) {
            $image = self::$page($rencontre);
            $pages[] = Gd::jpeg($image, 95);
            unset($image);
        }

        return PdfImages::depuisJpegs($pages, titre: 'Feuille de match - '.self::affiche($rencontre));
    }

    public static function nomFichier(Rencontre $rencontre): string
    {
        return 'feuille-de-match-'.($rencontre->numero ? Str::slug($rencontre->numero).'-' : '').Str::slug(self::affiche($rencontre));
    }

    private static function affiche(Rencontre $rencontre): string
    {
        return ($rencontre->equipeDomicile?->nom ?? 'À déterminer').' - '.($rencontre->equipeExterieur?->nom ?? 'À déterminer');
    }

    /**
     * @return Collection<int, Joueur>
     */
    public static function joueurs(?Equipe $equipe): Collection
    {
        if (! $equipe) {
            return collect();
        }

        return Joueur::query()->where('equipe_id', $equipe->id)->actifs()
            ->orderByRaw('numero is null')->orderBy('numero')->orderBy('nom')->get();
    }

    /**
     * Licences de l'équipe par joueur, ou null si le tournoi n'en utilise pas.
     *
     * @return Collection<int, Licence>|null
     */
    private static function licences(Rencontre $rencontre, ?Equipe $equipe): ?Collection
    {
        if (! Licence::query()->where('tournoi_id', $rencontre->tournoi_id)->exists()) {
            return null;
        }

        return Licence::query()->where('tournoi_id', $rencontre->tournoi_id)->where('equipe_id', $equipe?->id)->get()->keyBy('joueur_id');
    }

    // ------------------------------------------------------------------ pages

    private static function pageFeuille(Rencontre $rencontre): GdImage
    {
        $im = self::page($rencontre, 'FEUILLE DE MATCH', 1);
        $y = self::entete($im, $rencontre);

        // Score
        $termine = $rencontre->statut === StatutRencontre::Termine;
        self::cadre($im, self::M, $y, self::L - 2 * self::M, 110);
        Gd::texte($im, 'SCORE FINAL', 20, 800, self::GRIS, self::M + 24, $y + 44);
        $score = $termine ? $rencontre->score_domicile.'  –  '.$rencontre->score_exterieur : '____  –  ____';
        Gd::texte($im, $score, 44, 800, self::NAVY, (int) (self::L / 2), $y + 76, 'c');
        $tirs = $termine && $rencontre->tab_domicile !== null ? 'Tirs au but : '.$rencontre->tab_domicile.' – '.$rencontre->tab_exterieur : 'Tirs au but : ____ – ____';
        Gd::texte($im, $tirs, 20, 500, self::GRIS, self::L - self::M - 24, $y + 66, 'd');
        $y += 140;

        // Deux colonnes d'équipes
        $largeur = (int) ((self::L - 2 * self::M - 40) / 2);
        foreach ([[$rencontre->equipeDomicile, self::M, 'DOMICILE'], [$rencontre->equipeExterieur, self::M + $largeur + 40, 'EXTÉRIEUR']] as [$equipe, $x, $cote]) {
            self::colonneEquipe($im, $rencontre, $equipe, $cote, $x, $y, $largeur);
        }

        self::signatures($im, self::H - 300, ['Président / capitaine (domicile)', 'Arbitre principal', 'Président / capitaine (extérieur)']);

        return $im;
    }

    private static function colonneEquipe(GdImage $im, Rencontre $rencontre, ?Equipe $equipe, string $cote, int $x, int $y, int $largeur): void
    {
        Gd::texte($im, $cote, 18, 800, self::GRIS, $x, $y + 22);
        $nom = $equipe?->nom ?? 'À déterminer';
        Gd::texte($im, $nom, Gd::ajuster($nom, $largeur, 34, 20, 800), 800, self::NAVY, $x, $y + 66);
        $y += 86;
        imagefilledrectangle($im, $x, $y, $x + $largeur, $y + 4, Gd::c($im, self::NAVY));
        $y += 4;
        $cN = $x + 8;
        $cNom = $x + 70;
        $licences = self::licences($rencontre, $equipe);
        $cPoste = $x + $largeur - ($licences === null ? 200 : 330);
        $cQr = $x + $largeur - 90;
        Gd::texte($im, 'N°', 17, 800, self::GRIS, $cN, $y + 34);
        Gd::texte($im, 'JOUEUR', 17, 800, self::GRIS, $cNom, $y + 34);
        Gd::texte($im, $licences === null ? 'POSTE' : 'LICENCE', 17, 800, self::GRIS, $cPoste, $y + 34);
        $y += 48;

        $joueurs = self::joueurs($equipe);
        $h = 78;
        foreach ($joueurs->take(self::MAX_JOUEURS)->values() as $i => $joueur) {
            if ($i % 2 === 0) {
                imagefilledrectangle($im, $x, $y, $x + $largeur, $y + $h, Gd::c($im, [245, 247, 252]));
            }
            $cy = $y + (int) ($h / 2);
            Gd::texte($im, $joueur->numero !== null ? (string) $joueur->numero : '–', 24, 800, self::NAVY, $cN + 18, $cy + 9, 'c');
            $nomJ = trim(mb_strtoupper((string) $joueur->nom).' '.$joueur->prenom);
            $place = $cPoste - $cNom - 16;
            $t = Gd::ajuster($nomJ, $place, 23, 15, 600);
            Gd::texte($im, Gd::lignes($nomJ, $t, 600, $place, 1)[0] ?? $nomJ, $t, 600, [20, 24, 40], $cNom, $cy + 9);
            if ($licences !== null) {
                self::licence($im, $licences->get($joueur->id), $cPoste, $cy, $cQr, $y + 2);
            } elseif ($joueur->poste) {
                $poste = (string) $joueur->poste->getLabel();
                Gd::texte($im, $poste, Gd::ajuster($poste, $x + $largeur - $cPoste - 8, 17, 11, 500), 500, self::GRIS, $cPoste, $cy + 8);
            }
            imageline($im, $x, $y + $h, $x + $largeur, $y + $h, Gd::c($im, self::TRAIT));
            $y += $h;
        }
        if ($joueurs->isEmpty()) {
            Gd::texte($im, $equipe ? 'Aucun joueur dans l’effectif.' : 'Équipe pas encore connue.', 20, 500, self::GRIS, $x + 8, $y + 40);
        } elseif ($joueurs->count() > self::MAX_JOUEURS) {
            Gd::texte($im, '+ '.($joueurs->count() - self::MAX_JOUEURS).' autre(s) joueur(s) : voir la page « Contrôle des joueurs ».', 16, 500, self::GRIS, $x + 8, $y + 30);
        }
    }

    private static function licence(GdImage $im, ?Licence $licence, int $x, int $milieu, int $xQr, int $yQr): void
    {
        if (! $licence) {
            Gd::texte($im, 'Sans licence', 17, 500, self::GRIS, $x, $milieu + 8);

            return;
        }

        $numero = (string) $licence->numero_licence;
        Gd::texte($im, $numero, Gd::ajuster($numero, 230, 19, 13, 600), 600, [20, 24, 40], $x, $milieu + 2);
        Gd::texte($im, $licence->statut->getLabel(), 14, 600, $licence->statut === StatutLicence::Active ? [21, 128, 61] : [185, 28, 28], $x, $milieu + 26);
        // Le plus petit QR code (21 modules et 2 de marge), au pixel près : 3 px par module, sans flou.
        $png = QrPng::donnees($numero, 75);

        if ($png && $qr = @imagecreatefromstring($png)) {
            imagecopy($im, $qr, $xQr, $yQr, 0, 0, imagesx($qr), imagesy($qr));
        }
    }

    private static function pageControle(Rencontre $rencontre): GdImage
    {
        $im = self::page($rencontre, 'CONTRÔLE DES JOUEURS', 2);
        $y = self::entete($im, $rencontre);
        Gd::texte($im, 'À remplir par l’arbitre ou le commissaire avant le coup d’envoi : '.(self::licences($rencontre, null) === null ? 'chaque joueur présente une pièce d’identité.' : 'chaque joueur présente sa licence (QR code) et une pièce d’identité.'), 18, 500, self::GRIS, self::M, $y + 8);
        $y += 40;
        $largeur = (int) ((self::L - 2 * self::M - 40) / 2);
        foreach ([[$rencontre->equipeDomicile, self::M], [$rencontre->equipeExterieur, self::M + $largeur + 40]] as [$equipe, $x]) {
            $yy = $y;
            Gd::texte($im, $equipe?->nom ?? 'À déterminer', Gd::ajuster($equipe?->nom ?? 'À déterminer', $largeur, 28, 18, 800), 800, self::NAVY, $x, $yy + 36);
            $yy += 52;
            imagefilledrectangle($im, $x, $yy, $x + $largeur, $yy + 3, Gd::c($im, self::NAVY));
            $yy += 3;
            $cP = $x + $largeur - 190;
            $cI = $x + $largeur - 90;
            $licences = self::licences($rencontre, $equipe);
            foreach ([['N°', $x + 8], ['JOUEUR', $x + 64], ...($licences === null ? [] : [['LICENCE', $x + 300]]), ['PRÉSENT', $cP], ['IDENTITÉ', $cI]] as [$t, $cx]) {
                Gd::texte($im, $t, 14, 800, self::GRIS, $cx, $yy + 28);
            }
            $yy += 40;
            foreach (self::joueurs($equipe)->take(30)->values() as $i => $joueur) {
                $h = 52;
                if ($i % 2 === 0) {
                    imagefilledrectangle($im, $x, $yy, $x + $largeur, $yy + $h, Gd::c($im, [245, 247, 252]));
                }
                Gd::texte($im, $joueur->numero !== null ? (string) $joueur->numero : '–', 19, 800, self::NAVY, $x + 24, $yy + 34, 'c');
                $nomJ = trim(mb_strtoupper((string) $joueur->nom).' '.$joueur->prenom);
                Gd::texte($im, Gd::lignes($nomJ, 18, 600, $licences === null ? $cP - $x - 80 : 225, 1)[0] ?? $nomJ, 18, 600, [20, 24, 40], $x + 64, $yy + 34);
                if ($licences !== null) {
                    $licence = $licences->get($joueur->id);
                    $texte = $licence ? $licence->numero_licence.' · '.$licence->statut->getLabel() : 'Sans licence';
                    Gd::texte($im, $texte, Gd::ajuster($texte, $cP - $x - 315, 15, 11, 500), 500, $licence?->statut === StatutLicence::Active ? [20, 24, 40] : [185, 28, 28], $x + 300, $yy + 33);
                }
                foreach ([$cP + 22, $cI + 22] as $cx) {
                    imagerectangle($im, $cx, $yy + 12, $cx + 28, $yy + 40, Gd::c($im, self::NAVY));
                }
                imageline($im, $x, $yy + $h, $x + $largeur, $yy + $h, Gd::c($im, self::TRAIT));
                $yy += $h;
            }
        }
        self::signatures($im, self::H - 300, ['Arbitre principal', 'Commissaire du match', 'Délégué de l’organisation']);

        return $im;
    }

    private static function pageRapport(Rencontre $rencontre): GdImage
    {
        $im = self::page($rencontre, 'RAPPORT DES OFFICIELS', 3);
        $y = self::entete($im, $rencontre);
        $rencontre->load(['buts.joueur', 'buts.equipe', 'cartons.joueur', 'cartons.equipe']);
        $journal = EvenementRencontre::query()->with(['joueur', 'joueurEntrant', 'equipe'])->where('rencontre_id', $rencontre->id)
            ->whereIn('type', ['remplacement', 'incident'])->whereNull('annule_at')->orderBy('created_at')->get();
        $nomJ = fn (?Joueur $joueur): string => $joueur ? trim($joueur->prenom.' '.$joueur->nom).($joueur->numero !== null ? ' (n°'.$joueur->numero.')' : '') : '';
        $minute = fn (?int $m): string => $m !== null ? $m."'" : '';

        $buts = $rencontre->buts->sortBy('minute')->map(fn ($but): array => [$minute($but->minute), $but->equipe?->nom ?? '', $nomJ($but->joueur),
            $but->type === TypeBut::Normal ? 'But' : $but->type->getLabel()]);
        $y = self::tableau($im, $y, 'BUTS', ['Minute', 'Équipe', 'Joueur', 'Type'], [0.12, 0.3, 0.4, 0.18], $buts->values()->all(), 7);
        $cartons = $rencontre->cartons->sortBy('minute')->map(fn ($carton): array => [$minute($carton->minute), $carton->equipe?->nom ?? '', $nomJ($carton->joueur),
            match ($carton->type) {
                TypeCarton::Jaune => 'Jaune', TypeCarton::DeuxiemeJaune => '2e jaune', TypeCarton::Rouge => 'Rouge',
            }, (string) $carton->raison]);
        $y = self::tableau($im, $y, 'CARTONS', ['Minute', 'Équipe', 'Joueur', 'Carton', 'Motif'], [0.1, 0.24, 0.3, 0.12, 0.24], $cartons->values()->all(), 6);
        $remplacements = $journal->where('type', 'remplacement')->map(fn (EvenementRencontre $e): array => [$minute($e->minute), $e->equipe?->nom ?? '', $nomJ($e->joueur), $nomJ($e->joueurEntrant)]);
        $y = self::tableau($im, $y, 'REMPLACEMENTS', ['Minute', 'Équipe', 'Sort', 'Entre'], [0.12, 0.28, 0.3, 0.3], $remplacements->values()->all(), 5);

        // Incidents (saisis) puis rapports manuscrits
        $incidents = $journal->where('type', 'incident')->map(fn (EvenementRencontre $e): string => ($e->minute !== null ? $e->minute."' · " : '').($e->equipe ? $e->equipe->nom.' · ' : '').$e->details)->values();
        $y = self::zoneTexte($im, $y, 'INCIDENTS', $incidents->all(), 3);
        $observations = $rencontre->rapport;
        $y = self::zoneTexte($im, $y, 'RAPPORT DE L’ARBITRE', [], 4);
        self::zoneTexte($im, $y, 'RAPPORT DU COMMISSAIRE'.($observations ? ' (observations saisies en ligne)' : ''), $observations ? [Str::limit($observations, 400)] : [], 3);

        self::signatures($im, self::H - 300, ['Arbitre principal', 'Commissaire du match', 'Président (domicile)', 'Président (extérieur)']);

        return $im;
    }

    // ------------------------------------------------------------------ éléments communs

    private static function page(Rencontre $rencontre, string $titre, int $numero): GdImage
    {
        $im = imagecreatetruecolor(self::L, self::H);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagealphablending($im, true);
        // En attendant la charte : le nom de l'organisation à la place du logo.
        $organisation = (string) $rencontre->tournoi?->organisation?->nom;
        Gd::texte($im, $organisation, Gd::ajuster($organisation, 700, 34, 18, 800), 800, self::NAVY, self::M, 126);
        Gd::texte($im, $titre, 40, 800, self::NAVY, self::L - self::M, 112, 'd');
        Gd::texte($im, 'Match n° '.($rencontre->numero ?: $rencontre->id), 20, 600, self::GRIS, self::L - self::M, 146, 'd');
        imagefilledrectangle($im, self::M, 172, self::L - self::M, 176, Gd::c($im, self::NAVY));
        // Pied de page
        imageline($im, self::M, self::H - 80, self::L - self::M, self::H - 80, Gd::c($im, self::TRAIT));
        Gd::texte($im, $organisation.' · document officiel généré le '.now()->translatedFormat('j F Y à H\hi'), 15, 500, self::GRIS, self::M, self::H - 48);
        Gd::texte($im, 'Page '.$numero.' / 3', 15, 600, self::GRIS, self::L - self::M, self::H - 48, 'd');
        Filigrane::surImage($im, $rencontre->tournoi?->organisation, 15, self::GRIS, (int) (self::L / 2), self::H - 22, 'c');

        return $im;
    }

    /**
     * Tournoi, phase, date, lieu, arbitre, affiche. Retourne le y suivant.
     */
    private static function entete(GdImage $im, Rencontre $rencontre): int
    {
        $y = 220;
        $tournoi = (string) $rencontre->tournoi?->nom;
        Gd::texte($im, $tournoi, Gd::ajuster($tournoi, self::L - 2 * self::M, 30, 18, 800), 800, self::NAVY, self::M, $y);
        $y += 40;
        $infos = collect([
            $rencontre->poule?->nom ?? $rencontre->libellePhase(),
            $rencontre->date_heure ? ucfirst($rencontre->date_heure->translatedFormat('l j F Y')).' à '.$rencontre->date_heure->format('H\hi') : 'Date à fixer',
            $rencontre->terrain,
            $rencontre->arbitre ? 'Arbitre : '.$rencontre->arbitre->nomComplet() : 'Arbitre : ________________',
        ])->filter()->implode('   ·   ');
        Gd::texte($im, $infos, Gd::ajuster($infos, self::L - 2 * self::M, 20, 14, 500), 500, [20, 24, 40], self::M, $y);

        return $y + 40;
    }

    private static function cadre(GdImage $im, int $x, int $y, int $l, int $h): void
    {
        Gd::rectArrondi($im, $x, $y, $l, $h, 16, Gd::c($im, self::TRAIT));
        Gd::rectArrondi($im, $x + 2, $y + 2, $l - 4, $h - 4, 14, Gd::c($im, [255, 255, 255]));
    }

    /**
     * Tableau à lignes : les lignes réelles, complétées par des lignes vides à remplir à la main.
     *
     * @param  list<string>  $entetes
     * @param  list<float>  $parts
     * @param  list<list<string>>  $lignes
     */
    private static function tableau(GdImage $im, int $y, string $titre, array $entetes, array $parts, array $lignes, int $minimum): int
    {
        $l = self::L - 2 * self::M;
        Gd::texte($im, $titre, 22, 800, self::NAVY, self::M, $y + 28);
        $y += 40;
        $xs = [];
        $cx = self::M;
        foreach ($parts as $p) {
            $xs[] = $cx;
            $cx += (int) ($l * $p);
        }
        imagefilledrectangle($im, self::M, $y, self::M + $l, $y + 38, Gd::c($im, [235, 238, 247]));
        foreach ($entetes as $i => $t) {
            Gd::texte($im, $t, 15, 800, self::GRIS, $xs[$i] + 10, $y + 26);
        }
        $y += 38;
        $n = max($minimum, count($lignes));
        for ($k = 0; $k < $n; $k++) {
            foreach ($lignes[$k] ?? [] as $i => $v) {
                $place = (int) ($l * $parts[$i]) - 20;
                Gd::texte($im, Gd::lignes((string) $v, 16, 500, $place, 1)[0] ?? '', 16, 500, [20, 24, 40], $xs[$i] + 10, $y + 30);
            }
            imageline($im, self::M, $y + 44, self::M + $l, $y + 44, Gd::c($im, self::TRAIT));
            $y += 44;
        }
        foreach (array_slice($xs, 1) as $x) {
            imageline($im, $x, $y - 44 * $n - 38, $x, $y, Gd::c($im, self::TRAIT));
        }

        return $y + 26;
    }

    /**
     * @param  list<string>  $textes
     */
    private static function zoneTexte(GdImage $im, int $y, string $titre, array $textes, int $lignesVides): int
    {
        $l = self::L - 2 * self::M;
        Gd::texte($im, $titre, 22, 800, self::NAVY, self::M, $y + 28);
        $y += 46;
        $lignes = [];
        foreach ($textes as $t) {
            foreach (Gd::lignes((string) $t, 17, 500, $l - 20, 4) as $ligne) {
                $lignes[] = $ligne;
            }
        }
        $n = max($lignesVides, count($lignes));
        for ($k = 0; $k < $n; $k++) {
            if (isset($lignes[$k])) {
                Gd::texte($im, $lignes[$k], 17, 500, [20, 24, 40], self::M + 10, $y + 30);
            }
            imageline($im, self::M, $y + 42, self::M + $l, $y + 42, Gd::c($im, self::TRAIT));
            $y += 42;
        }

        return $y + 20;
    }

    /**
     * @param  list<string>  $roles
     */
    private static function signatures(GdImage $im, int $y, array $roles): void
    {
        $n = count($roles);
        $gap = 30;
        $l = (int) ((self::L - 2 * self::M - ($n - 1) * $gap) / $n);
        foreach ($roles as $i => $role) {
            $x = self::M + $i * ($l + $gap);
            self::cadre($im, $x, $y, $l, 190);
            Gd::texte($im, $role, Gd::ajuster($role, $l - 30, 17, 12, 700), 700, self::GRIS, $x + 16, $y + 34);
            Gd::texte($im, 'Nom et signature', 13, 500, self::TRAIT, $x + 16, $y + 172);
        }
    }
}
