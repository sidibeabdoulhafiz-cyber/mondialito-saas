<?php

namespace App\Filament\Organisateur\Widgets;

use App\Enums\Fonction;
use App\Enums\StatutDemandePresidence;
use App\Enums\StatutEquipe;
use App\Enums\StatutLicence;
use App\Enums\StatutRencontre;
use App\Filament\Organisateur\Resources\DemandesPresidence\DemandePresidenceResource;
use App\Filament\Organisateur\Resources\Equipes\EquipeResource;
use App\Filament\Organisateur\Resources\Licences\LicenceResource;
use App\Filament\Organisateur\Resources\OffresBillets\OffreBilletResource;
use App\Filament\Organisateur\Resources\Rencontres\RencontreResource;
use App\Models\Billet;
use App\Models\DemandePresidence;
use App\Models\Ecriture;
use App\Models\Equipe;
use App\Models\Joueur;
use App\Models\Licence;
use App\Models\Paiement;
use App\Models\Rencontre;
use App\Support\OrganisationCourante;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ce qui attend l'organisation aujourd'hui (reprise de Mondialito Sports : widget AFaire), chiffres de son
 * organisation seulement. La recette ne compte jamais les paiements de test.
 */
class AFaire extends StatsOverviewWidget
{
    protected string $view = 'filament.organisateur.a-faire';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return app(OrganisationCourante::class)->get()?->roleDe(auth()->user())?->estStaff() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return ['chiffres' => $this->getStats()];
    }

    protected function getStats(): array
    {
        $equipes = Equipe::query()->where('statut', StatutEquipe::EnAttente)->count();
        $surListe = Equipe::query()->where('statut', StatutEquipe::ListeAttente)->count();
        $presidences = DemandePresidence::query()->where('statut', StatutDemandePresidence::EnAttente)->count();
        $retraits = Joueur::query()->whereNotNull('retrait_demande_at')->count();
        $aujourdhui = Rencontre::query()->whereDate('date_heure', today())->count();
        $direct = Rencontre::query()->where('statut', StatutRencontre::EnCours)->count();
        $licences = Licence::query()->where('statut', StatutLicence::Active)->count();

        $organisation = app(OrganisationCourante::class)->get();
        $billetterie = OffreBilletResource::canViewAny();
        $recette = $billetterie && $organisation->aLaFonction(Fonction::Recettes) ? (int) Ecriture::query()->where('est_test', false)->sum('net') : null;

        return [
            ...($billetterie ? [
                Stat::make('Billets émis', Billet::query()->where('statut', '!=', 'annule')->count())
                    ->description($recette === null ? 'Tous tournois' : 'Recette nette : '.Paiement::francs($recette))
                    ->icon(Heroicon::OutlinedTicket)->color('primary')->url(OffreBilletResource::getUrl('index')),
            ] : []),
            Stat::make('Inscriptions à valider', $equipes)
                ->description(($equipes ? 'Équipes en attente' : 'Rien en attente').($surListe ? ' · '.$surListe.' en liste d’attente' : ''))
                ->icon(Heroicon::OutlinedUserGroup)->color($equipes ? 'warning' : 'success')
                ->url(EquipeResource::getUrl('index')),
            Stat::make('Demandes de présidence', $presidences)
                ->description($presidences ? 'À accepter ou refuser' : 'Rien en attente')
                ->icon(Heroicon::OutlinedIdentification)->color($presidences ? 'warning' : 'success')
                ->url(DemandePresidenceResource::getUrl('index')),
            Stat::make('Retraits de joueurs demandés', $retraits)
                ->description($retraits ? 'Demandés par les présidents' : 'Rien en attente')
                ->icon(Heroicon::OutlinedUserMinus)->color($retraits ? 'warning' : 'success')
                ->url(EquipeResource::getUrl('index')),
            Stat::make('Matchs aujourd’hui', $aujourdhui)
                ->description($direct ? $direct.' en direct' : 'Aucun en direct')
                ->icon(Heroicon::OutlinedCalendarDays)->color($direct ? 'danger' : 'gray')
                ->url(RencontreResource::getUrl('index')),
            Stat::make('Licences actives', $licences)
                ->description('Joueurs licenciés, tous tournois')
                ->icon(Heroicon::OutlinedIdentification)->color('primary')
                ->url(LicenceResource::getUrl('index')),
        ];
    }
}
