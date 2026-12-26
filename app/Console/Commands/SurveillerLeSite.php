<?php

namespace App\Console\Commands;

use App\Support\Exploitation\Surveillance;
use Illuminate\Console\Command;

class SurveillerLeSite extends Command
{
    protected $signature = 'surveillance:suivre';

    protected $description = 'Contrôle le site et prévient l’équipe quand un point tombe en panne ou revient';

    public function handle(): int
    {
        foreach (Surveillance::suivre() as $point) {
            $this->line(($point['ok'] ? 'ok     ' : 'PANNE  ').$point['nom'].' : '.$point['detail']);
        }

        return self::SUCCESS;
    }
}
