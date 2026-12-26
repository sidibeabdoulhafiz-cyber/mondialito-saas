<?php

namespace App\Console\Commands;

use App\Models\Organisation;
use App\Support\Facturation\Facturation;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class FacturerLesOrganisateurs extends Command
{
    protected $signature = 'facturation:suivre {--mois= : mois à facturer (AAAA-MM), le mois dernier par défaut}';

    protected $description = 'Facture le mois écoulé, relance les factures en retard et suspend après les jours de grâce';

    public function handle(): int
    {
        if (! Facturation::estActive()) {
            $this->info('Facturation éteinte (FACTURATION_ACTIVE) : rien à faire.');

            return self::SUCCESS;
        }

        $option = $this->option('mois');

        if ($option !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $option) !== 1) {
            $this->error('Écrivez le mois ainsi : 2027-01.');

            return self::INVALID;
        }

        $mois = $option ? CarbonImmutable::parse($option.'-01') : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();

        if ($mois->addMonth()->isFuture()) {
            $this->error('Ce mois n’est pas terminé.');

            return self::INVALID;
        }

        $factures = 0;

        // Relancé chaque jour : chaque ligne n'est facturée qu'une fois.
        foreach (Organisation::query()->with('forfait')->lazyById() as $organisation) {
            $factures += rescue(fn (): bool => Facturation::facturer($organisation, $mois) !== null, false) ? 1 : 0;
        }

        $bilan = Facturation::suivre();
        $this->info($factures.' facture(s), '.$bilan['relances'].' relance(s), '.$bilan['suspensions'].' suspension(s).');

        return self::SUCCESS;
    }
}
