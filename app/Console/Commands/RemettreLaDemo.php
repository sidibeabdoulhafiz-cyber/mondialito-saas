<?php

namespace App\Console\Commands;

use App\Support\Exploitation\Demo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Remet le site de démonstration à zéro. Efface toute la base : refusé partout ailleurs.
 */
class RemettreLaDemo extends Command
{
    protected $signature = 'demo:remettre';

    protected $description = 'Efface et recrée les données du site de démonstration';

    public function handle(): int
    {
        if (! Demo::estActive()) {
            $this->error('Refusé : il faut APP_ENV=demo et DEMO_ACTIVE=true.');

            return self::FAILURE;
        }

        $this->call('down', ['--retry' => 30]);

        try {
            $this->callSilently('migrate:fresh', ['--seed' => true, '--force' => true]);

            // Fichiers envoyés par les visiteurs.
            foreach (['public', 'local'] as $disque) {
                foreach (Storage::disk($disque)->directories() as $dossier) {
                    Storage::disk($disque)->deleteDirectory($dossier);
                }
            }

            $this->callSilently('cache:clear');
        } finally {
            $this->call('up');
        }

        $this->info('Démonstration remise à zéro.');

        return self::SUCCESS;
    }
}
