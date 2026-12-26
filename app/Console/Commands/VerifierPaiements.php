<?php

namespace App\Console\Commands;

use App\Models\CompteEncaissement;
use App\Support\OrganisationCourante;
use App\Support\Paiements\Paiements;
use Illuminate\Console\Command;

class VerifierPaiements extends Command
{
    protected $signature = 'paiements:verifier {--heures=48 : paiements ouverts depuis ce nombre d\'heures au plus}';

    protected $description = 'Redemande à SasPay l\'état des paiements en attente de chaque organisation';

    public function handle(OrganisationCourante $courante): int
    {
        $comptes = $courante->sansFiltre(fn () => CompteEncaissement::query()->with('organisation')->whereNotNull('saspay_cle')->get());

        foreach ($comptes as $compte) {
            // Une organisation en erreur ne prive pas les autres de leur contrôle.
            $confirmes = rescue(fn (): int => $courante->pour($compte->organisation, fn (): int => Paiements::verifierLesRecents((int) $this->option('heures'))), 0);

            if ($confirmes > 0) {
                $this->info($compte->organisation->nom.' : '.$confirmes.' paiement(s) confirmé(s).');
            }
        }

        return self::SUCCESS;
    }
}
