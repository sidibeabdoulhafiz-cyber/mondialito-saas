<?php

namespace App\Console\Commands;

use App\Support\Exploitation\EssaiDePaiement;
use App\Support\Exploitation\Version;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Contrôle après une mise en ligne (cahier des charges) : le site sert-il cette version, ses styles, ses scripts et une
 * page de tournoi, et un paiement de test aboutit-il ? Lancé depuis la nouvelle version ; un échec fait revenir à la précédente.
 */
class VerifierLaMiseEnLigne extends Command
{
    protected $signature = 'mise-en-ligne:verifier {adresse : adresse publique du site} {--page=* : page à ouvrir en plus, par exemple celle d’un tournoi}';

    protected $description = 'Vérifie que le site en ligne sert bien cette version';

    public function handle(): int
    {
        $adresse = rtrim((string) $this->argument('adresse'), '/');

        try {
            $sante = Http::timeout(15)->retry(5, 2000, throw: false)->acceptJson()->get($adresse.'/sante');
            $this->exiger($sante->ok(), 'La page de santé répond '.$sante->status().'.');
            $this->exiger($sante->json('version') === Version::code(), 'Version en ligne : '.$sante->json('version').', attendue : '.Version::code().'.');

            // Le fichier servi par le serveur web, et non celui lu par PHP : ils ont déjà différé chez l'ancien hébergeur.
            $manifeste = Http::timeout(15)->get($adresse.'/build/manifest.json');
            $this->exiger($manifeste->ok() && hash('sha256', $manifeste->body()) === Version::manifeste(), 'Le site ne sert pas les styles et scripts de cette version.');

            foreach (collect($manifeste->json())->pluck('file')->unique() as $fichier) {
                $this->exiger(Http::timeout(15)->get($adresse.'/build/'.$fichier)->ok(), 'Fichier absent : build/'.$fichier.'.');
            }

            foreach (['/', '/organisateur/login', ...$this->option('page')] as $page) {
                $url = str_starts_with($page, 'http') ? $page : $adresse.$page;
                $this->exiger(Http::timeout(20)->get($url)->ok(), 'La page '.$url.' ne s’ouvre pas.');
            }

            if (EssaiDePaiement::estPossible()) {
                EssaiDePaiement::faire();
                $this->line('Paiement de test : réussi.');
            } else {
                $this->line('Paiement de test : non fait ici (il est fermé en production ou dans les réglages).');
            }
        } catch (Throwable $erreur) {
            $this->error($erreur->getMessage());

            return self::FAILURE;
        }

        $this->info('Le site sert bien la version '.Version::code().'.');

        return self::SUCCESS;
    }

    private function exiger(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new RuntimeException($message);
        }
    }
}
