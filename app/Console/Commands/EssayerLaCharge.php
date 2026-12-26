<?php

namespace App\Console\Commands;

use CurlHandle;
use Illuminate\Console\Command;

/**
 * Test de charge (cahier des charges : 1 000 visiteurs sur un match en direct). Chaque visiteur ouvre la page, puis la
 * recharge après une pause, comme un vrai lecteur. À lancer depuis une autre machine que le serveur testé.
 */
class EssayerLaCharge extends Command
{
    protected $signature = 'charge:essayer {adresse : page à ouvrir} {--visiteurs=1000} {--duree=60 : en secondes} {--pause=15 : secondes entre deux pages d’un visiteur}';

    protected $description = 'Simule des visiteurs sur une page du site et mesure les temps de réponse';

    public function handle(): int
    {
        $adresse = (string) $this->argument('adresse');
        $hote = (string) parse_url($adresse, PHP_URL_HOST);
        $domaine = (string) config('app.domaine');

        // Seulement notre propre site : cet outil gênerait celui de quelqu'un d'autre.
        if ($hote !== $domaine && ! str_ends_with($hote, '.'.$domaine)) {
            $this->error('Refusé : seules les pages de '.$domaine.' peuvent être testées.');

            return self::FAILURE;
        }

        [$visiteurs, $duree, $pause] = [max(1, min(2000, (int) $this->option('visiteurs'))), max(1, min(600, (int) $this->option('duree'))), max(0.0, (float) $this->option('pause'))];
        [$temps, $codes, $retard] = $this->lancer($adresse, $visiteurs, $duree, $pause);
        sort($temps);
        $total = count($temps);
        $reussies = $codes[200] ?? 0;
        $rang = fn (float $part): int => $total ? (int) round($temps[min($total - 1, (int) floor($total * $part))] * 1000) : 0;
        ksort($codes);

        $this->table(['Mesure', 'Résultat'], [
            ['Visiteurs', $visiteurs],
            ['Pages demandées', $total],
            ['Pages par seconde', round($total / $duree, 1)],
            ['Réponses', collect($codes)->map(fn (int $nombre, int $code): string => ($code ?: 'sans réponse').' : '.$nombre)->implode(', ')],
            ['La moitié en moins de', $rang(0.5).' ms'],
            ['95 % en moins de', $rang(0.95).' ms'],
            ['La plus lente', $rang(1).' ms'],
            ['Pages encore attendues à la fin', $retard],
        ]);

        // Objectifs du cahier des charges : 95 % en moins de 500 ms, et au plus une erreur sur mille.
        $bon = $total > 0 && $retard < $visiteurs * 0.05 && $rang(0.95) < 500 && $reussies >= $total * 0.999;
        $bon ? $this->info('Objectif atteint.') : $this->warn('Objectif non atteint : 95 % en moins de 500 ms, sans erreur.');

        return $bon ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{0: list<float>, 1: array<int, int>, 2: int} temps, codes de réponse, pages encore attendues
     */
    private function lancer(string $adresse, int $visiteurs, int $duree, float $pause): array
    {
        $multi = curl_multi_init();
        curl_multi_setopt($multi, CURLMOPT_MAX_TOTAL_CONNECTIONS, $visiteurs);
        $debut = microtime(true);
        $fin = $debut + $duree;
        [$temps, $codes, $enCours] = [[], [], 0];
        /** @var array<int, array{0: float, 1: CurlHandle}> $attente visiteurs et heure de leur prochaine page */
        $attente = [];

        // Arrivées étalées : mille personnes n'appuient pas à la même milliseconde.
        for ($i = 0; $i < $visiteurs; $i++) {
            $curl = curl_init($adresse);
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'Test de charge']);
            $attente[] = [$debut + ($i / $visiteurs) * min(max($pause, 1), $duree / 2), $curl];
        }

        while (($maintenant = microtime(true)) < $fin) {
            foreach ($attente as $cle => [$quand, $curl]) {
                if ($quand <= $maintenant) {
                    curl_multi_add_handle($multi, $curl);
                    $enCours++;
                    unset($attente[$cle]);
                }
            }

            curl_multi_exec($multi, $actives);

            while ($fini = curl_multi_info_read($multi)) {
                $curl = $fini['handle'];
                $code = $fini['result'] === CURLE_OK ? (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) : 0;
                $codes[$code] = ($codes[$code] ?? 0) + 1;
                $temps[] = (float) curl_getinfo($curl, CURLINFO_TOTAL_TIME);
                curl_multi_remove_handle($multi, $curl);
                $enCours--;
                $attente[] = [microtime(true) + $pause, $curl];
            }

            $actives > 0 ? curl_multi_select($multi, 0.02) : usleep(5000);
        }

        curl_multi_close($multi);

        return [$temps, $codes, $enCours];
    }
}
