<?php

namespace App\Console\Commands;

use App\Support\Exploitation\Sauvegarde;
use Illuminate\Console\Command;
use RuntimeException;

class SauvegarderLaBase extends Command
{
    protected $signature = 'sauvegarde:faire';

    protected $description = 'Sauvegarde la base, relit le fichier, le copie hors du serveur et efface les plus anciens';

    public function handle(): int
    {
        $nom = Sauvegarde::faire();
        $manquantes = Sauvegarde::verifier($nom);

        // Les anciennes ne s'effacent qu'après une sauvegarde complète.
        if ($manquantes !== []) {
            throw new RuntimeException('Tables absentes de la sauvegarde : '.implode(', ', $manquantes));
        }

        Sauvegarde::nettoyer();
        $this->info($nom.(Sauvegarde::copier($nom) ? ' : faite et copiée hors du serveur.' : ' : faite, sans copie hors du serveur (SAUVEGARDE_DISQUE_COPIE).'));

        return self::SUCCESS;
    }
}
