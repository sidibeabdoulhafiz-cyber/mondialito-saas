<?php

namespace App\Filament\Plateforme\Widgets;

use App\Enums\StatutOrganisation;
use App\Filament\Plateforme\Resources\DemandesSupport\DemandeSupportResource;
use App\Filament\Plateforme\Resources\Factures\FactureResource;
use App\Filament\Plateforme\Resources\Organisations\OrganisationResource;
use App\Models\Paiement;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * Tableau de bord de la plateforme (cahier des charges) : organisations, ventes, commissions, ce qui revient aux
 * organisateurs, factures et support. Comptés en base, toutes organisations confondues, sans les paiements de test.
 */
class ChiffresPlateforme extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '120s';

    protected function getStats(): array
    {
        $organisations = DB::table('organisations')->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut');
        $enAttente = (int) ($organisations[StatutOrganisation::EnAttente->value] ?? 0);
        $mois = DB::table('ecritures')->where('est_test', false)->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('coalesce(sum(brut), 0) as brut, coalesce(sum(commission), 0) as commission, coalesce(sum(net), 0) as net')->first();
        $factures = DB::table('factures')->where('statut', 'a_payer')->selectRaw('count(*) as nombre, coalesce(sum(total), 0) as total')->first();
        $retard = DB::table('factures')->where('statut', 'a_payer')->where('echeance', '<', today()->toDateString())->count();
        $support = DB::table('demandes_support')->whereNull('repondue_at')->count();
        $actifs = DB::table('tournois')->whereIn('statut', ['ouvert', 'en_cours'])->count();

        return [
            Stat::make('Organisations actives', (int) ($organisations[StatutOrganisation::Active->value] ?? 0))
                ->description($enAttente ? $enAttente.' à valider' : ((int) ($organisations[StatutOrganisation::Suspendue->value] ?? 0)).' suspendue(s)')
                ->icon(Heroicon::OutlinedBuildingOffice2)->color($enAttente ? 'warning' : 'success')->url(OrganisationResource::getUrl('index')),
            Stat::make('Tournois ouverts ou en cours', $actifs)->icon(Heroicon::OutlinedTrophy),
            Stat::make('Ventes du mois', Paiement::francs((int) $mois->brut))->description('Pour les organisateurs : '.Paiement::francs((int) $mois->net))->icon(Heroicon::OutlinedBanknotes),
            Stat::make('Commissions du mois', Paiement::francs((int) $mois->commission))->description('Facturées au début du mois suivant')->icon(Heroicon::OutlinedPercentBadge),
            Stat::make('Factures à recevoir', Paiement::francs((int) $factures->total))->description($factures->nombre.' facture(s), '.$retard.' en retard')
                ->icon(Heroicon::OutlinedDocumentCurrencyDollar)->color($retard ? 'danger' : 'success')->url(FactureResource::getUrl('index')),
            Stat::make('Questions sans réponse', $support)->icon(Heroicon::OutlinedLifebuoy)->color($support ? 'warning' : 'success')->url(DemandeSupportResource::getUrl('index')),
        ];
    }
}
