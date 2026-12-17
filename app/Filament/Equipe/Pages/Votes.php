<?php

namespace App\Filament\Equipe\Pages;

use App\Enums\Fonction;
use App\Models\Organisation;
use App\Models\Vote;
use App\Models\VoteCandidat;
use App\Support\Votes\Votes as GestionDesVotes;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Votes ouverts de l'organisation (repris de Mondialito Sports) : tout compte vérifié vote, une voix par vote.
 */
class Votes extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandThumbUp;

    protected static ?string $title = 'Votes';

    protected static ?int $navigationSort = 20;

    public static function canAccess(): bool
    {
        $organisation = Filament::getTenant();

        return $organisation instanceof Organisation && $organisation->aLaFonction(Fonction::VotesGratuits);
    }

    public function getSubheading(): ?string
    {
        return 'Une voix par compte et par vote.';
    }

    public function content(Schema $schema): Schema
    {
        $votes = Vote::query()->publies()->with(['candidats', 'tournoi'])->latest()->get()
            ->filter(fn (Vote $vote): bool => $vote->etat() !== 'clos')->values();

        if ($votes->isEmpty()) {
            return $schema->components([Callout::make('Aucun vote en cours')->description('Les votes de l’organisation apparaîtront ici.')->info()]);
        }

        return $schema->components($votes->map(fn (Vote $vote): Section => $this->section($vote))->all());
    }

    private function section(Vote $vote): Section
    {
        $deja = GestionDesVotes::aDejaVote($vote, Filament::auth()->user());

        return Section::make($vote->titre)
            ->description(collect([$vote->tournoi?->nom, $vote->fin_at ? 'Clôture le '.$vote->fin_at->translatedFormat('j F à H\hi') : null])->filter()->implode(' · ') ?: null)
            ->schema(array_values(array_filter([
                $vote->description ? Text::make($vote->description) : null,
                match (true) {
                    $deja !== null => Callout::make('Votre voix est enregistrée')->description('Vous avez voté pour '.$deja->candidat?->nom.'.')->success(),
                    $vote->etat() === 'a_venir' => Callout::make('Le vote n’est pas encore ouvert')
                        ->description($vote->debut_at ? 'Ouverture le '.$vote->debut_at->translatedFormat('j F à H\hi').'.' : null)->info(),
                    // Une seule action « voter » de la page, rendue pour chaque candidat avec son identifiant.
                    default => View::make('filament.equipe.voter')->viewData(['candidats' => $vote->candidats]),
                },
            ])));
    }

    /**
     * Voix pour un candidat (son identifiant en argument).
     */
    public function voterAction(): Action
    {
        return Action::make('voter')
            ->label(fn (array $arguments): string => ($candidat = VoteCandidat::query()->find($arguments['candidat'] ?? 0))
                ? $candidat->nom.($candidat->precision ? ' · '.$candidat->precision : '') : 'Voter')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => 'Voter pour '.VoteCandidat::query()->findOrFail($arguments['candidat'] ?? 0)->nom.' ?')
            ->modalDescription('Une seule voix par compte : vous ne pourrez pas changer d’avis.')
            ->modalSubmitActionLabel('Voter')
            ->action(function (array $arguments): void {
                $candidat = VoteCandidat::query()->with('vote')->findOrFail($arguments['candidat'] ?? 0);
                $cle = 'vote:'.Filament::auth()->id();
                abort_if(RateLimiter::tooManyAttempts($cle, 20), 429);
                RateLimiter::hit($cle, 300);

                try {
                    GestionDesVotes::voter($candidat->vote, $candidat, Filament::auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

                    return;
                }

                Notification::make()->success()->title('Merci ! Votre voix pour '.$candidat->nom.' est enregistrée.')->send();
            });
    }
}
