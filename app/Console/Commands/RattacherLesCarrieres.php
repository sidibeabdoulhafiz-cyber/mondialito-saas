<?php

namespace App\Console\Commands;

use App\Support\Carrieres\Carrieres;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('carrieres:rattacher')]
#[Description('Rattache à une carrière les fiches joueurs qui n’en ont pas (sans doublon, relançable).')]
class RattacherLesCarrieres extends Command
{
    public function handle(): int
    {
        $this->info(Carrieres::rattacherTout().' fiche(s) rattachée(s).');

        return self::SUCCESS;
    }
}
