<?php

namespace App\Filament\Equipe\Pages;

use App\Enums\Fonction;
use App\Models\Organisation;
use App\Models\Paiement;
use App\Models\Vote;
use App\Models\VoteCandidat;
use App\Models\VoteParticipation;
use App\Support\Votes\Votes as GestionDesVotes;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Votes ouverts de l'organisation (repris de Mondialito Sports) : tout compte vérifié vote, une voix
 * par vote gratuit, ou les voix qu'il achète.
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
        return 'Vote gratuit : une voix par compte. Vote payant : une ou plusieurs voix, comptées dès le paiement confirmé.';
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

        $miennes = $vote->estGratuit() ? collect() : $vote->participations()->with(['candidat', 'paiements'])->where('user_id', Filament::auth()->id())->oldest('id')->get();

        return Section::make($vote->titre)
            ->description(collect([$vote->tournoi?->nom, $vote->regleAffichee(), $vote->fin_at ? 'Clôture le '.$vote->fin_at->translatedFormat('j F à H\hi') : null])->filter()->implode(' · ') ?: null)
            ->schema(array_values(array_filter([
                $vote->description ? Text::make($vote->description) : null,
                match (true) {
                    $deja !== null => Callout::make('Votre voix est enregistrée')->description('Vous avez voté pour '.$deja->candidat?->nom.'.')->success(),
                    $vote->etat() === 'a_venir' => Callout::make('Le vote n’est pas encore ouvert')
                        ->description($vote->debut_at ? 'Ouverture le '.$vote->debut_at->translatedFormat('j F à H\hi').'.' : null)->info(),
                    // Une seule action « voter » de la page, rendue pour chaque candidat avec son identifiant.
                    default => View::make('filament.equipe.voter')->viewData(['candidats' => $vote->candidats]),
                },
                ($comptees = $miennes->where('statut', 'comptee'))->isNotEmpty()
                    ? Callout::make('Vos voix comptées')->description($comptees->groupBy('vote_candidat_id')->map(fn (Collection $voix): string => $voix->sum('voix').' pour '.$voix->first()->candidat->nom)->implode(', ').'.')->success() : null,
            ])))
            ->footerActions($miennes->where('statut', 'en_attente')->map(fn (VoteParticipation $participation): Action => Action::make('payer'.$participation->id)
                ->label('Payer ou annuler : '.$participation->voix.' voix pour '.$participation->candidat->nom)->link()
                ->url(PagePaiement::urlDe($participation->paiements->last())))->values()->all());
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
            ->modalDescription(fn (array $arguments): string => ($vote = $this->vote($arguments))->estGratuit() ? 'Une seule voix par compte : vous ne pourrez pas changer d’avis.' : $vote->regleAffichee().'. Vos voix comptent dès le paiement confirmé.')
            ->modalSubmitActionLabel(fn (array $arguments): string => $this->vote($arguments)->estGratuit() ? 'Voter' : 'Continuer vers le paiement')
            ->schema(fn (array $arguments): array => ($vote = $this->vote($arguments))->estGratuit() ? [] : [
                TextInput::make('voix')->label('Nombre de voix')->integer()->required()->default(1)->minValue(1)->maxValue($vote->max_voix_par_achat)->live(debounce: 400)
                    ->helperText('De 1 à '.$vote->max_voix_par_achat.' voix par achat.'),
                Text::make(fn (Get $get): string => 'Total à payer, tout compris : '.Paiement::francs($vote->prix_voix * max(1, min($vote->max_voix_par_achat, (int) $get('voix'))))),
            ])
            ->action(function (array $arguments, array $data): void {
                $candidat = VoteCandidat::query()->with('vote')->findOrFail($arguments['candidat'] ?? 0);
                $cle = 'vote:'.Filament::auth()->id();
                abort_if(RateLimiter::tooManyAttempts($cle, 20), 429);
                RateLimiter::hit($cle, 300);

                try {
                    $participation = GestionDesVotes::voter($candidat->vote, $candidat, Filament::auth()->user(), (int) ($data['voix'] ?? 1));
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();

                    return;
                }

                if ($participation->statut === 'en_attente') {
                    $this->redirect(PagePaiement::urlDe($participation->paiements()->firstOrFail()));

                    return;
                }

                Notification::make()->success()->title('Merci ! Votre voix pour '.$candidat->nom.' est enregistrée.')->send();
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function vote(array $arguments): Vote
    {
        return VoteCandidat::query()->with('vote')->findOrFail($arguments['candidat'] ?? 0)->vote;
    }
}
