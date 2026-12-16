<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * PDF minimal (format A4 portrait) dont chaque page est une image JPEG pleine page.
 * Sans dépendance : suffisant pour une affiche ou un calendrier prêts à imprimer et à envoyer.
 */
final class PdfImages
{
    /** @param  array<int, string>  $jpegs  contenus binaires JPEG */
    public static function depuisJpegs(array $jpegs, float $largeur = 595.28, float $hauteur = 841.89, string $titre = 'Document'): string
    {
        $objets = [];
        $pages = [];
        $n = 3 + 1;   // 1 catalogue, 2 pages, 3 infos ; ensuite 3 objets par page
        foreach ($jpegs as $i => $jpeg) {
            [$l, $h] = getimagesizefromstring($jpeg) ?: [1240, 1754];
            $img = $n;
            $contenu = $n + 1;
            $page = $n + 2;
            $n += 3;
            $objets[$img] = '<< /Type /XObject /Subtype /Image /Width '.$l.' /Height '.$h.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream";
            $flux = sprintf('q %.2F 0 0 %.2F 0 0 cm /Im%d Do Q', $largeur, $hauteur, $i);
            $objets[$contenu] = '<< /Length '.strlen($flux)." >>\nstream\n".$flux."\nendstream";
            $objets[$page] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im%d %d 0 R >> >> /Contents %d 0 R >>', $largeur, $hauteur, $i, $img, $contenu);
            $pages[] = $page.' 0 R';
        }
        $objets[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objets[2] = '<< /Type /Pages /Kids ['.implode(' ', $pages).'] /Count '.count($pages).' >>';
        $objets[3] = '<< /Title ('.self::chaine($titre).') /Producer ('.self::chaine((string) config('app.name')).') >>';
        ksort($objets);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $positions = [];
        foreach ($objets as $num => $corps) {
            $positions[$num] = strlen($pdf);
            $pdf .= $num." 0 obj\n".$corps."\nendobj\n";
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objets));
        $pdf .= "xref\n0 ".($max + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= isset($positions[$i]) ? sprintf("%010d 00000 n \n", $positions[$i]) : "0000000000 65535 f \n";
        }

        return $pdf.'trailer << /Size '.($max + 1)." /Root 1 0 R /Info 3 0 R >>\nstartxref\n".$xref."\n%%EOF";
    }

    /** Texte d'un dictionnaire PDF : caractères non ASCII retirés, parenthèses échappées. */
    private static function chaine(string $s): string
    {
        $s = Str::ascii($s);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }
}
