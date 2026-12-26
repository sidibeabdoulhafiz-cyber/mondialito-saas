<?php

namespace App\Console\Commands;

use App\Support\Exploitation\Sauvegarde;
use Illuminate\Console\Command;

class SauvegarderLesFichiers extends Command
{
    protected $signature = 'sauvegarde:fichiers';

    protected $description = 'Archive les fichiers envoyés (photos, logos, reçus), copie l’archive hors du serveur et efface les plus anciennes';

    public function handle(): int
    {
        $nom = Sauvegarde::fichiers();
        Sauvegarde::nettoyer();
        $this->info($nom.(Sauvegarde::copier($nom) ? ' : faite et copiée hors du serveur.' : ' : faite, sans copie hors du serveur (SAUVEGARDE_DISQUE_COPIE).'));

        return self::SUCCESS;
    }
}
