<?php

namespace App\Console\Commands;

use App\Support\Exploitation\EssaiDeRestauration;
use Illuminate\Console\Command;

class EssayerLaRestauration extends Command
{
    protected $signature = 'sauvegarde:essayer';

    protected $description = 'Recharge la dernière sauvegarde dans une base à part et compte ses lignes';

    public function handle(): int
    {
        $essai = EssaiDeRestauration::faire();
        $this->info($essai['nom'].' : '.$essai['tables'].' tables et '.$essai['lignes'].' lignes rechargées.');

        return self::SUCCESS;
    }
}
