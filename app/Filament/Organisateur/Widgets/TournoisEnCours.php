<?php

namespace App\Filament\Organisateur\Widgets;

use App\Enums\StatutEquipe;
use App\Enums\StatutRencontre;
use App\Enums\StatutTournoi;
use App\Filament\Organisateur\Resources\Tournois\TournoiResource;
use App\Models\Tournoi;
use App\Support\OrganisationCourante;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Où en est chaque tournoi : équipes inscrites tant qu'il est ouvert, matchs joués quand il a commencé.
 */
class TournoisEnCours extends Widget
{
    protected string $view = 'filament.organisateur.tournois-en-cours';

    protected static bool $isLazy = false;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 1];

    public static function canView(): bool
    {
        return app(OrganisationCourante::class)->get()?->roleDe(auth()->user())?->estStaff() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $tournois = Tournoi::query()->whereIn('statut', [StatutTournoi::EnCours, StatutTournoi::Ouvert, StatutTournoi::Brouillon])
            ->withCount([
                'equipes as inscrites_count' => fn (Builder $query) => $query->where('statut', StatutEquipe::Inscrite),
                'rencontres as matchs_count' => fn (Builder $query) => $query->where('statut', '!=', StatutRencontre::Annule),
                'rencontres as joues_count' => fn (Builder $query) => $query->where('statut', StatutRencontre::Termine),
            ])
            ->orderByRaw('case statut when ? then 0 when ? then 1 else 2 end', [StatutTournoi::EnCours->value, StatutTournoi::Ouvert->value])
            ->orderBy('date_debut')->limit(6)->get();

        return [
            'tournois' => $tournois->map(function (Tournoi $tournoi): array {
                [$fait, $total, $unite] = $tournoi->statut === StatutTournoi::EnCours
                    ? [$tournoi->joues_count, $tournoi->matchs_count, 'matchs joués']
                    : [$tournoi->inscrites_count, (int) $tournoi->max_equipes, 'équipes inscrites'];

                return ['tournoi' => $tournoi, 'texte' => $total ? $fait.' / '.$total.' '.$unite : 'Calendrier à préparer', 'part' => $total ? min(100, (int) round($fait * 100 / $total)) : 0,
                    'lien' => TournoiResource::canEdit($tournoi) ? TournoiResource::getUrl('edit', ['record' => $tournoi]) : null];
            }),
            'tous' => TournoiResource::canViewAny() ? TournoiResource::getUrl('index') : null,
        ];
    }
}
