<?php

namespace App\Filament\Organisateur\Widgets;

use App\Enums\StatutRencontre;
use App\Filament\Organisateur\Resources\Rencontres\Pages\FeuilleDuMatch;
use App\Filament\Organisateur\Resources\Rencontres\RencontreResource;
use App\Models\Rencontre;
use App\Support\OrganisationCourante;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Matchs en cours, puis les prochains programmés, avec un accès direct à la feuille de match.
 */
class ProchainsMatchs extends Widget
{
    protected string $view = 'filament.organisateur.prochains-matchs';

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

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
        $matchs = Rencontre::query()->with(['tournoi', 'poule', 'equipeDomicile', 'equipeExterieur'])
            ->where(fn (Builder $query) => $query->where('statut', StatutRencontre::EnCours)
                ->orWhere(fn (Builder $query) => $query->where('statut', StatutRencontre::Planifie)->where('date_heure', '>=', today())))
            ->orderByRaw("case statut when 'en_cours' then 0 else 1 end")->orderBy('date_heure')->limit(6)->get();

        return [
            'matchs' => $matchs->map(fn (Rencontre $match): array => [
                'match' => $match,
                'lien' => FeuilleDuMatch::canAccess(['record' => $match]) ? RencontreResource::getUrl('feuille', ['record' => $match]) : null,
            ]),
            'aProgrammer' => Rencontre::query()->where('statut', StatutRencontre::Planifie)->whereNull('date_heure')->count(),
            'tous' => RencontreResource::getUrl('index'),
        ];
    }
}
