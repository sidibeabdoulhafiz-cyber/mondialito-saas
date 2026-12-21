<?php

namespace App\Console\Commands;

use App\Support\Tournois\RappelTirage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Envoie le rappel du tirage au sort la veille (J-1), pour les tournois qui l'ont activé (repris de Mondialito Sports).
 */
#[Signature('tirage:rappels')]
#[Description('Rappel par e-mail du tirage au sort, la veille, aux présidents d’équipe')]
class RappelerTirages extends Command
{
    public function handle(): int
    {
        $this->info(RappelTirage::envoyerLesRappelsDuJour().' rappel(s) envoyé(s).');

        return self::SUCCESS;
    }
}
